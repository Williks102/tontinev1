<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Models\WalletTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Seul point d'entrée pour modifier un solde. Chaque opération :
 *  - s'exécute dans une transaction, avec verrou sur la ligne de l'utilisateur (pas de lecture-calcul-écriture concurrente) ;
 *  - ne peut jamais rendre le solde négatif (vérifié ici, et par une contrainte en base) ;
 *  - écrit une ligne immuable dans le journal, avec le solde résultant ;
 *  - est idempotente quand une référence est fournie : rejouer la même référence ne change rien.
 */
class WalletService
{
    public function credit(string $userId, int $amount, string $type, string $description, ?string $reference = null, array $meta = []): WalletTransaction
    {
        return $this->apply($userId, $this->positive($amount), $type, $description, $reference, $meta);
    }

    /** @throws InsufficientFundsException */
    public function debit(string $userId, int $amount, string $type, string $description, ?string $reference = null, array $meta = []): WalletTransaction
    {
        return $this->apply($userId, -$this->positive($amount), $type, $description, $reference, $meta);
    }

    private function positive(int $amount): int
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Le montant doit être un entier strictement positif.');
        }

        return $amount;
    }

    private function apply(string $userId, int $signedAmount, string $type, string $description, ?string $reference, array $meta): WalletTransaction
    {
        return DB::transaction(function () use ($userId, $signedAmount, $type, $description, $reference, $meta) {
            // Verrou : les opérations d'un même utilisateur sont sérialisées
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            if ($reference !== null) {
                $existing = WalletTransaction::query()->where('reference', $reference)->first();
                if ($existing) {
                    return $existing; // déjà appliquée : idempotence
                }
            }

            $newBalance = $user->balance + $signedAmount;
            if ($newBalance < 0) {
                throw new InsufficientFundsException;
            }

            $user->balance = $newBalance;
            $user->save();

            $transaction = new WalletTransaction;
            $transaction->forceFill([
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $signedAmount,
                'balance_after' => $newBalance,
                'reference' => $reference,
                'description' => $description,
                'meta' => $meta ?: null,
            ])->save();

            return $transaction;
        });
    }
}
