<?php

namespace App\Services;

use App\Contracts\SmsGateway;
use App\Exceptions\SmsUnavailableException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Vérification du numéro par code SMS à 6 chiffres.
 *  - Le code n'est jamais stocké ni journalisé en clair (HMAC avec la clé de l'application).
 *  - Durée de vie courte, nombre d'essais limité (le code est brûlé au-delà), un seul code valide à la fois,
 *    délai minimum entre deux envois.
 */
class OtpService
{
    public function __construct(private SmsGateway $sms) {}

    /** @throws RuntimeException message destiné à l'utilisateur (code HTTP dans getCode) */
    public function request(User $user): void
    {
        if ($user->phone_verified_at) {
            throw new RuntimeException('Votre numéro est déjà vérifié.', 409);
        }

        DB::transaction(function () use ($user) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail(); // sérialise les demandes d'un même utilisateur

            $last = DB::table('otp_codes')->where('user_id', $user->id)->orderByDesc('created_at')->first();
            $wait = config('tontine.otp.resend_seconds');
            if ($last && now()->diffInSeconds($last->created_at, true) < $wait) {
                throw new RuntimeException('Patientez un instant avant de demander un nouveau code.', 429);
            }

            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

            // Un seul code valide : les précédents sont brûlés
            DB::table('otp_codes')->where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            DB::table('otp_codes')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'phone' => $user->phone,
                'code_hash' => $this->hash($user->id, $code), 'expires_at' => now()->addMinutes(config('tontine.otp.ttl_minutes')), 'created_at' => now(),
            ]);

            try {
                $this->sms->send($user->phone, "Votre code Tontine Pro : {$code}. Il expire dans ".config('tontine.otp.ttl_minutes').' minutes.');
            } catch (SmsUnavailableException) {
                throw new RuntimeException('La vérification par SMS n\'est pas disponible pour le moment.', 503);
            }
        });
    }

    /**
     * @throws RuntimeException
     */
    public function verify(User $user, string $code): void
    {
        // Le résultat sort de la transaction par valeur : lever une exception à l'intérieur annulerait le décompte des essais
        $result = DB::transaction(function () use ($user, $code): string {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->fresh()->phone_verified_at) {
                return 'ok';
            }

            $row = DB::table('otp_codes')->where('user_id', $user->id)->whereNull('consumed_at')->orderByDesc('created_at')->lockForUpdate()->first();
            if (! $row || now()->greaterThan($row->expires_at)) {
                return 'expired';
            }
            if ($row->attempts >= config('tontine.otp.max_attempts')) {
                DB::table('otp_codes')->where('id', $row->id)->update(['consumed_at' => now()]);

                return 'locked';
            }

            if (! hash_equals($row->code_hash, $this->hash($user->id, $code))) {
                DB::table('otp_codes')->where('id', $row->id)->increment('attempts');

                return 'mismatch';
            }

            DB::table('otp_codes')->where('id', $row->id)->update(['consumed_at' => now()]);
            User::query()->whereKey($user->id)->update(['phone_verified_at' => now()]);

            return 'ok';
        });

        match ($result) {
            'expired' => throw new RuntimeException('Code expiré : demandez-en un nouveau.', 422),
            'locked' => throw new RuntimeException('Trop d\'essais : demandez un nouveau code.', 422),
            'mismatch' => throw new RuntimeException('Code incorrect.', 422),
            default => null,
        };
    }

    private function hash(string $userId, string $code): string
    {
        return hash_hmac('sha256', $userId.':'.$code, (string) config('app.key'));
    }
}
