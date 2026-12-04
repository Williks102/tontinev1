<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Exceptions\PaymentGatewayException;
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Recharge du portefeuille par Mobile Money.
 *
 * Règle d'or : le portefeuille n'est crédité QU'APRÈS avoir relu l'état réel de la transaction chez le
 * prestataire. Le corps d'un webhook n'est jamais cru sur parole, il sert seulement de déclencheur.
 */
class DepositService
{
    public const RESULT_CREDITED = 'credited';
    public const RESULT_PENDING = 'pending';
    public const RESULT_FAILED = 'failed';
    public const RESULT_REVIEW = 'review';
    public const RESULT_ALREADY = 'already';
    /** Le prestataire n'a pas pu être interrogé : le webhook doit être rejoué. */
    public const RESULT_UNVERIFIABLE = 'unverifiable';

    public function __construct(private WalletService $wallet) {}

    /** Prestataire (FeexPay, Paystack) correspondant à son code. */
    public function gateway(string $provider): PaymentGateway
    {
        return match ($provider) {
            'feexpay' => app(FeexPayService::class),
            'paystack' => app(PaystackService::class),
            default => throw new InvalidArgumentException('Prestataire de paiement inconnu.'),
        };
    }

    /**
     * Prestataires proposés et réellement configurés.
     *
     * @return list<string>
     */
    public function availableProviders(): array
    {
        return array_values(array_filter(
            config('tontine.payment_providers'),
            fn (string $p) => match ($p) {
                'feexpay' => FeexPayService::isConfigured(),
                'paystack' => filled(config('services.paystack.secret_key')),
                default => false,
            },
        ));
    }

    /** @throws PaymentGatewayException si le prestataire refuse ou est injoignable (la recharge est alors marquée échouée) */
    public function create(User $user, string $provider, int $amount, ?string $network, ?string $phone): Deposit
    {
        $deposit = new Deposit;
        $deposit->forceFill([
            'user_id' => $user->id,
            'provider' => $provider,
            'network' => $network,
            'phone' => $phone,
            'amount' => $amount,
            'status' => Deposit::PENDING,
        ])->save();

        try {
            $result = $this->gateway($provider)->initiate($deposit, $user);
        } catch (PaymentGatewayException $e) {
            Log::error('Recharge : le prestataire a refusé ou est injoignable', ['deposit_id' => $deposit->id, 'provider' => $provider, 'error' => $e->getMessage()]);
            $deposit->forceFill(['status' => Deposit::FAILED, 'failure_reason' => 'gateway_error'])->save();

            throw $e;
        }

        $deposit->forceFill(['provider_reference' => $result['reference'], 'payment_url' => $result['payment_url']])->save();

        return $deposit;
    }

    /** Relit l'état chez le prestataire et applique le résultat (au plus une fois). */
    public function reconcile(Deposit $deposit): string
    {
        if ($deposit->status !== Deposit::PENDING) {
            return self::RESULT_ALREADY;
        }
        if (blank($deposit->provider_reference)) {
            return self::RESULT_PENDING;
        }

        try {
            $tx = $this->gateway($deposit->provider)->transactionStatus($deposit->provider_reference);
        } catch (PaymentGatewayException $e) {
            Log::warning('Recharge : état de la transaction illisible', ['deposit_id' => $deposit->id, 'error' => $e->getMessage()]);

            return self::RESULT_UNVERIFIABLE;
        }

        if ($tx['status'] === 'FAILED') {
            Deposit::query()->whereKey($deposit->id)->where('status', Deposit::PENDING)
                ->update(['status' => Deposit::FAILED, 'failure_reason' => 'payment_failed', 'updated_at' => now()]);

            return self::RESULT_FAILED;
        }

        if ($tx['status'] !== 'SUCCESSFUL') {
            return self::RESULT_PENDING;
        }

        return DB::transaction(function () use ($deposit, $tx) {
            $locked = Deposit::query()->whereKey($deposit->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== Deposit::PENDING) {
                return self::RESULT_ALREADY;
            }

            // Le montant réellement payé doit être exactement celui demandé : sinon aucun crédit automatique
            if ($tx['amount'] !== $locked->amount) {
                Log::critical('Recharge : montant payé différent du montant demandé, à traiter manuellement', [
                    'deposit_id' => $locked->id, 'expected' => $locked->amount, 'received' => $tx['amount'],
                ]);
                $locked->forceFill(['status' => Deposit::REVIEW, 'failure_reason' => 'amount_mismatch'])->save();

                return self::RESULT_REVIEW;
            }

            $this->wallet->credit(
                $locked->user_id,
                $locked->amount,
                'deposit',
                'Recharge Mobile Money',
                'deposit:'.$locked->id,
                ['deposit_id' => $locked->id, 'provider' => $locked->provider],
            );
            $locked->forceFill(['status' => Deposit::SUCCEEDED, 'credited_at' => now()])->save();

            // Parrainage : la première vraie recharge du filleul déclenche (ou non) le bonus, dans la même transaction
            app(ReferralService::class)->onDeposit($locked->user_id, $locked->amount);

            return self::RESULT_CREDITED;
        });
    }
}
