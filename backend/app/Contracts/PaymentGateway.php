<?php

namespace App\Contracts;

use App\Exceptions\PaymentGatewayException;
use App\Models\Deposit;
use App\Models\User;

/** Prestataire de paiement Mobile Money (FeexPay, Paystack). */
interface PaymentGateway
{
    /**
     * Lance un encaissement pour une recharge.
     *
     * @return array{reference: string, payment_url: ?string}
     *
     * @throws PaymentGatewayException
     */
    public function initiate(Deposit $deposit, User $user): array;

    /**
     * État réel de la transaction chez le prestataire : seule source de vérité (le corps d'un webhook
     * n'est jamais cru sur parole).
     *
     * @return array{status: 'SUCCESSFUL'|'FAILED'|'PENDING', amount: int}
     *
     * @throws PaymentGatewayException
     */
    public function transactionStatus(string $reference): array;
}
