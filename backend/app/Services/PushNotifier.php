<?php

namespace App\Services;

use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notifications push Android via Firebase Cloud Messaging (API HTTP v1).
 * Sans FIREBASE_CREDENTIALS, tout est silencieusement désactivé.
 * Une notification ne fait JAMAIS échouer l'action qui l'a déclenchée, et n'est envoyée qu'après validation de la transaction.
 */
class PushNotifier
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function dispatchTo(string $userId, string $title, string $body, array $data = []): void
    {
        if (! $this->credentials()) {
            return;
        }

        DB::afterCommit(fn () => $this->sendNow($userId, $title, $body, $data));
    }

    public function sendNow(string $userId, string $title, string $body, array $data = []): void
    {
        try {
            $credentials = $this->credentials();
            $tokens = Device::query()->where('user_id', $userId)->pluck('push_token')->all();
            if (! $credentials || $tokens === []) {
                return;
            }

            $access = $this->accessToken($credentials);
            $url = "https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send";

            foreach ($tokens as $token) {
                $response = Http::timeout(5)->withToken($access)->acceptJson()->post($url, ['message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map('strval', $data), // FCM n'accepte que des chaînes
                    'android' => ['priority' => 'HIGH', 'notification' => ['channel_id' => 'default', 'sound' => 'default']],
                ]]);

                if ($response->successful()) {
                    continue;
                }
                $code = collect($response->json('error.details', []))->pluck('errorCode')->filter()->first();
                if ($code === 'UNREGISTERED' || $response->json('error.status') === 'NOT_FOUND') {
                    Device::query()->where('push_token', $token)->delete(); // application désinstallée
                } else {
                    Log::warning('push: FCM refused a message', ['status' => $response->status(), 'error' => $response->json('error.status')]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('push: send failed', ['error' => $e->getMessage()]);
        }
    }

    private function credentials(): ?array
    {
        $raw = config('tontine.push.firebase_credentials');
        if (! $raw) {
            return null;
        }
        $json = str_starts_with(trim($raw), '{') ? $raw : base64_decode($raw, true);
        $data = $json ? json_decode($json, true) : null;

        return is_array($data) && isset($data['project_id'], $data['client_email'], $data['private_key']) ? $data : null;
    }

    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm_access_token', now()->addMinutes(50), function () use ($credentials) {
            $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $now = time();
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $credentials['client_email'], 'scope' => self::SCOPE, 'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now, 'exp' => $now + 3600,
            ]));
            openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

            return Http::asForm()->timeout(5)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ])->throw()->json('access_token');
        });
    }
}
