<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Exceptions\FeexPayException;
use App\Models\Deposit;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/** FeexPay (API v2) : encaissement Mobile Money par push USSD (requesttopay) et lecture du statut. */
class FeexPayService implements PaymentGateway
{
    /** Réseaux de Côte d'Ivoire : code → libellé. */
    public const NETWORKS = [
        'mtn_ci' => 'MTN MoMo',
        'orange_ci' => 'Orange Money',
        'moov_ci' => 'Moov Money',
        'wave_ci' => 'Wave',
    ];

    /** Réseaux dont le paiement redirige vers une page (lien de paiement) et exige return_url / cancel_url. */
    public const REDIRECT_NETWORKS = ['wave_ci', 'orange_ci'];

    public static function isConfigured(): bool
    {
        return filled(config('services.feexpay.api_key')) && filled(config('services.feexpay.shop_id'));
    }

    /** Signature attendue : HMAC-SHA256 hex de « timestamp.delivery_id.corps_brut ». */
    public static function signature(string $timestamp, string $deliveryId, string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$deliveryId.'.'.$rawBody, $secret);
    }

    /**
     * L'en-tête peut contenir plusieurs valeurs « v1=<hex> » séparées par des virgules (renouvellement du secret) :
     * une seule suffit. Comparaison en temps constant.
     *
     * @param  list<string|null>  $secrets
     */
    public static function isValidSignature(string $rawBody, ?string $header, ?string $timestamp, ?string $deliveryId, array $secrets): bool
    {
        if (blank($header) || blank($timestamp) || blank($deliveryId)) {
            return false;
        }

        $received = [];
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'v1=')) {
                $received[] = strtolower(substr($part, 3));
            }
        }

        $valid = false;
        foreach (array_filter($secrets) as $secret) {
            $expected = self::signature($timestamp, $deliveryId, $rawBody, $secret);
            foreach ($received as $candidate) {
                $valid = hash_equals($expected, $candidate) || $valid;
            }
        }

        return $valid;
    }

    public function initiate(Deposit $deposit, User $user): array
    {
        $network = (string) $deposit->network;
        if (! array_key_exists($network, self::NETWORKS)) {
            throw new FeexPayException('Réseau Mobile Money non pris en charge.');
        }

        $body = [
            'shop' => config('services.feexpay.shop_id'),
            'amount' => $deposit->amount,
            'phoneNumber' => Phone::forFeexPay($deposit->phone) ?? $deposit->phone,
            // FeexPay : sans caractères spéciaux et 30 caractères au plus
            'description' => 'TontinePro'.substr(str_replace('-', '', $deposit->id), -18),
        ];

        // Wave et Orange passent par une page de paiement : FeexPay exige alors les adresses de retour
        if (in_array($network, self::REDIRECT_NETWORKS, true)) {
            $returnUrl = config('services.feexpay.return_url') ?: url('/');
            $body['return_url'] = $returnUrl;
            $body['cancel_url'] = $returnUrl;
        }

        $data = $this->request('post', "/api/transactions/public/requesttopay/{$network}", $body);

        if (blank($data['reference'] ?? null)) {
            throw new FeexPayException('Réponse FeexPay inattendue.');
        }

        // Wave et Orange peuvent renvoyer un lien de paiement à ouvrir ; le nom du champ n'est pas documenté
        $url = null;
        foreach (['payment_url', 'paymentUrl', 'url', 'link', 'redirect_url'] as $key) {
            if (! empty($data[$key]) && is_string($data[$key]) && str_starts_with($data[$key], 'https://')) {
                $url = $data[$key];
                break;
            }
        }

        return ['reference' => (string) $data['reference'], 'payment_url' => $url];
    }

    public function transactionStatus(string $reference): array
    {
        $data = $this->request('get', '/api/transactions/public/single/status/'.rawurlencode($reference));
        $status = strtoupper((string) ($data['status'] ?? ''));

        return [
            'status' => in_array($status, ['SUCCESSFUL', 'FAILED'], true) ? $status : 'PENDING',
            'amount' => (int) round((float) ($data['amount'] ?? 0)),
        ];
    }

    private function client(): PendingRequest
    {
        if (! self::isConfigured()) {
            throw new FeexPayException("FeexPay n'est pas configuré.");
        }

        return Http::baseUrl(config('services.feexpay.base_url'))
            ->withToken(config('services.feexpay.api_key'))
            ->acceptJson()
            ->asJson()
            ->timeout(25);
    }

    private function request(string $method, string $path, array $body = []): array
    {
        try {
            $response = $method === 'get' ? $this->client()->get($path) : $this->client()->{$method}($path, $body);
        } catch (FeexPayException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FeexPayException('FeexPay est injoignable.', 0, $e);
        }

        if ($response->failed()) {
            $message = $response->json('message');
            $message = is_array($message) ? implode(' ; ', array_map('strval', $message)) : (string) $message;

            // Corps tronqué et numéros de téléphone masqués : le journal dit quel champ est refusé sans exposer de données
            $detail = preg_replace('/\d{8,}/', '***', mb_substr((string) $response->body(), 0, 400));

            throw new FeexPayException("FeexPay a refusé la requête (HTTP {$response->status()}) : ".($message !== '' ? $message : 'sans détail')." | {$detail}");
        }

        return $response->json() ?? [];
    }
}
