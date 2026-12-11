<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pièces d'identité : upload direct mobile → Cloudinary en livraison privée (« authenticated »), jamais accessibles par
 * une URL publique. L'API ne signe que les paramètres d'upload et ne fait jamais confiance à une URL fournie par le client.
 */
class CloudinaryService
{
    public const IDENTITY_FORMATS = 'jpg,jpeg,png,webp';

    /** Valeur nettoyée : espace ou guillemets collés dans le tableau de bord de l'hébergeur ne doivent pas casser la signature. */
    private function setting(string $key): string
    {
        return trim((string) config("services.cloudinary.{$key}"), " \t\n\r\0\x0B\"'");
    }

    public function isConfigured(): bool
    {
        return filled($this->setting('cloud_name')) && filled($this->setting('api_key')) && filled($this->setting('api_secret'));
    }

    public function identityFolderFor(string $userId): string
    {
        return 'tontine/ids/'.$userId;
    }

    /** Identifiant public valide : dans le dossier privé de CET utilisateur, rien d'autre. */
    public function identityPublicIdPattern(string $userId): string
    {
        return '/^'.preg_quote($this->identityFolderFor($userId), '/').'\/[A-Za-z0-9_-]{1,100}$/';
    }

    /** @return array<string, mixed> */
    public function signIdentityUpload(string $userId, ?int $timestamp = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary n\'est pas configuré.');
        }

        // Formats d'image seulement : le format fait partie de la signature, Cloudinary refuse tout autre fichier
        $params = ['allowed_formats' => self::IDENTITY_FORMATS, 'folder' => $this->identityFolderFor($userId), 'timestamp' => $timestamp ?? time(), 'type' => 'authenticated'];

        return [
            'cloud_name' => $this->setting('cloud_name'),
            'api_key' => $this->setting('api_key'),
            'timestamp' => $params['timestamp'],
            'folder' => $params['folder'],
            'allowed_formats' => self::IDENTITY_FORMATS,
            'type' => 'authenticated',
            'signature' => $this->sign($params),
            'upload_url' => 'https://api.cloudinary.com/v1_1/'.$this->setting('cloud_name').'/image/upload',
        ];
    }

    /** URL de consultation (administrateur) d'une pièce privée : signée par le secret d'API. */
    public function signedIdentityUrl(string $publicId): string
    {
        $path = $publicId.'.jpg';
        $signature = substr(strtr(base64_encode(sha1($path.$this->setting('api_secret'), true)), '+/', '-_'), 0, 8);

        return sprintf('https://res.cloudinary.com/%s/image/authenticated/s--%s--/%s', $this->setting('cloud_name'), $signature, $path);
    }

    public function destroyIdentity(string $publicId): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $params = ['public_id' => $publicId, 'timestamp' => time(), 'type' => 'authenticated'];
            $response = Http::asForm()->timeout(10)->post(
                'https://api.cloudinary.com/v1_1/'.$this->setting('cloud_name').'/image/destroy',
                $params + ['api_key' => $this->setting('api_key'), 'signature' => $this->sign($params)],
            );

            return $response->successful() && $response->json('result') === 'ok';
        } catch (\Throwable) {
            return false;
        }
    }

    private function sign(array $params): string
    {
        ksort($params);

        return sha1(collect($params)->map(fn ($v, $k) => "{$k}={$v}")->implode('&').$this->setting('api_secret'));
    }
}
