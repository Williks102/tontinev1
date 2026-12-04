<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Exceptions\PaystackException;
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class PaystackService implements PaymentGateway
{
    /** Préfixe des références créées par Tontine Pro. */
    public const REFERENCE_PREFIX = 'tp-';

    /**
     * Paystack attend le montant « en sous-unité ». En XOF il n'y a pas de sous-unité, mais la
     * documentation exige quand même de multiplier par 100.
     */
    public static function toSubunit(int $amount): int
    {
        return $amount * 100;
    }

    public static function fromSubunit(int $amount): int
    {
        return intdiv($amount, 100);
    }

    /** Signature HMAC-SHA512 du corps brut de la requête, avec la clé secrète. */
    public static function signature(string $rawBody, string $secret): string
    {
        return hash_hmac('sha512', $rawBody, $secret);
    }

    public static function isValidSignature(string $rawBody, ?string $header, ?string $secret): bool
    {
        if (blank($secret) || blank($header)) {
            return false;
        }

        return hash_equals(self::signature($rawBody, $secret), strtolower(trim($header)));
    }

    public function initiate(Deposit $deposit, User $user): array
    {
        $reference = self::REFERENCE_PREFIX.str_replace('-', '', (string) Str::uuid());

        $data = $this->request('post', '/transaction/initialize', array_filter([
            // Paystack exige un e-mail : on fabrique une adresse neutre si l'utilisateur n'en a pas
            'email' => $user->email ?: 'u'.substr(str_replace('-', '', $user->id), 0, 16).'@'.config('tontine.placeholder_email_domain'),
            'amount' => self::toSubunit($deposit->amount),
            'currency' => config('tontine.currency'),
            'reference' => $reference,
            'callback_url' => config('services.paystack.callback_url') ?: null,
        ], fn ($v) => $v !== null));

        if (blank($data['authorization_url'] ?? null) || blank($data['reference'] ?? null)) {
            throw new PaystackException('Réponse Paystack inattendue.');
        }

        return ['reference' => (string) $data['reference'], 'payment_url' => (string) $data['authorization_url']];
    }

    public function transactionStatus(string $reference): array
    {
        $data = $this->request('get', '/transaction/verify/'.rawurlencode($reference));
        $status = strtolower((string) ($data['status'] ?? ''));

        return [
            'status' => match ($status) {
                'success' => 'SUCCESSFUL',
                'failed', 'abandoned', 'reversed' => 'FAILED',
                default => 'PENDING',
            },
            'amount' => self::fromSubunit((int) ($data['amount'] ?? 0)),
        ];
    }

    private function client(): PendingRequest
    {
        $secret = config('services.paystack.secret_key');

        if (blank($secret)) {
            throw new PaystackException("Paystack n'est pas configuré.");
        }

        return Http::baseUrl(config('services.paystack.base_url'))
            ->withToken($secret)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function request(string $method, string $path, array $body = []): array
    {
        try {
            $response = $method === 'get' ? $this->client()->get($path) : $this->client()->{$method}($path, $body);
        } catch (PaystackException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new PaystackException('Paystack est injoignable.', 0, $e);
        }

        if ($response->failed() || $response->json('status') !== true) {
            throw new PaystackException('Paystack a refusé la requête : '.($response->json('message') ?? $response->status()));
        }

        return $response->json() ['data'] ?? [];
    }
}
