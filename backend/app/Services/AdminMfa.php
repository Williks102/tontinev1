<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/** Codes à usage unique (TOTP, RFC 6238) des comptes administrateurs. Un code accepté ne sert qu'une fois. */
class AdminMfa
{
    public function __construct(private readonly Google2FA $google2fa = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl('Tontine Pro', $user->phone, $secret);
    }

    /** Vérifie le code et consomme son pas de temps, sous verrou, pour qu'il ne puisse pas être rejoué. */
    public function verify(User $user, string $code): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return DB::transaction(function () use ($user, $code) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if (! $locked || $locked->totp_secret === null) {
                return false;
            }

            $step = $this->google2fa->verifyKeyNewer($locked->totp_secret, $code, $locked->totp_last_step ?? 0, 1);
            // Sans dernier pas connu, la bibliothèque renvoie un booléen : on part de 0 pour toujours recevoir le pas accepté
            if ($step === false || ! is_int($step)) {
                return false;
            }

            $locked->forceFill(['totp_last_step' => $step])->save();

            return true;
        });
    }
}
