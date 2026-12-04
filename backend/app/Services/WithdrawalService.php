<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\WithdrawalException;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;

/**
 * Retrait vers Mobile Money (SPEC.md §4) : pending → approved → paid, ou rejected / cancelled avec remboursement.
 *
 *  - Le montant est DÉBITÉ À LA DEMANDE (mis de côté) : l'utilisateur ne peut pas le dépenser deux fois pendant la validation.
 *  - Le virement Mobile Money est fait par l'administrateur, qui saisit ensuite sa référence : aucune connexion automatique
 *    à un prestataire de paiement sortant n'est faite ici.
 *  - Chaque transition vérifie le statut sous verrou : un clic rejoué ne rembourse ni ne paie deux fois.
 *  - Un retrait payé est définitif.
 */
class WithdrawalService
{
    public function __construct(private WalletService $wallet, private PushNotifier $push) {}

    public function request(User $user, int $amount, string $network, string $phone): Withdrawal
    {
        $cfg = config('tontine.withdrawal');
        if ($amount < $cfg['min'] || $amount > $cfg['max']) {
            throw new WithdrawalException('Le montant doit être compris entre '.number_format($cfg['min'], 0, ',', ' ').' et '.number_format($cfg['max'], 0, ',', ' ').' FCFA.');
        }

        return DB::transaction(function () use ($user, $amount, $network, $phone, $cfg) {
            // Verrou sur l'utilisateur : deux demandes simultanées ne dépassent ni la limite ni le solde
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $open = Withdrawal::query()->where('user_id', $user->id)->whereIn('status', [Withdrawal::PENDING, Withdrawal::APPROVED])->count();
            if ($open >= $cfg['max_pending']) {
                throw new WithdrawalException('Vous avez déjà '.$cfg['max_pending'].' retraits en cours de traitement.', 409, 'TOO_MANY_PENDING');
            }

            $withdrawal = new Withdrawal;
            $withdrawal->forceFill(['user_id' => $user->id, 'amount' => $amount, 'phone' => $phone, 'network' => $network, 'status' => Withdrawal::PENDING])->save();

            try {
                $this->wallet->debit($user->id, $amount, 'withdrawal', 'Demande de retrait Mobile Money', "withdrawal:{$withdrawal->id}", ['withdrawal_id' => $withdrawal->id]);
            } catch (InsufficientFundsException) {
                throw new WithdrawalException('Solde insuffisant.', 422, 'INSUFFICIENT_BALANCE');
            }

            return $withdrawal;
        });
    }

    /** L'utilisateur annule sa demande tant qu'elle n'est pas validée. */
    public function cancel(User $user, string $id): Withdrawal
    {
        return DB::transaction(function () use ($user, $id) {
            $w = $this->lock($id);
            if ($w->user_id !== $user->id) {
                throw new WithdrawalException('Retrait introuvable.', 404);
            }
            if ($w->status !== Withdrawal::PENDING) {
                throw new WithdrawalException('Ce retrait ne peut plus être annulé.', 409, 'NOT_PENDING');
            }

            $w->status = Withdrawal::CANCELLED;
            $w->save();
            $this->refund($w, 'Retrait annulé');

            return $w;
        });
    }

    public function approve(User $admin, string $id): Withdrawal
    {
        return DB::transaction(function () use ($admin, $id) {
            $w = $this->lock($id);
            $this->guardNotOwn($admin, $w);
            if ($w->status !== Withdrawal::PENDING) {
                throw new WithdrawalException('Ce retrait n\'est plus en attente.', 409, 'NOT_PENDING');
            }

            $w->forceFill(['status' => Withdrawal::APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
            AuditLogger::log($admin, 'withdrawal.approve', 'withdrawal', $w->id, ['amount' => $w->amount]);
            $this->push->dispatchTo($w->user_id, 'Retrait validé', 'Votre retrait de '.$this->fcfa($w->amount).' est validé, le virement arrive.', ['withdrawal_id' => $w->id]);

            return $w;
        });
    }

    /** L'administrateur a envoyé l'argent et saisit la référence du transfert. */
    public function markPaid(User $admin, string $id, string $payoutReference): Withdrawal
    {
        return DB::transaction(function () use ($admin, $id, $payoutReference) {
            $w = $this->lock($id);
            $this->guardNotOwn($admin, $w);
            if ($w->status !== Withdrawal::APPROVED) {
                throw new WithdrawalException('Ce retrait doit d\'abord être validé.', 409, 'NOT_APPROVED');
            }

            $w->forceFill(['status' => Withdrawal::PAID, 'paid_at' => now(), 'payout_reference' => $payoutReference])->save();
            AuditLogger::log($admin, 'withdrawal.paid', 'withdrawal', $w->id, ['amount' => $w->amount, 'payout_reference' => $payoutReference]);
            $this->push->dispatchTo($w->user_id, 'Retrait envoyé', $this->fcfa($w->amount).' ont été envoyés sur votre Mobile Money.', ['withdrawal_id' => $w->id]);

            return $w;
        });
    }

    /** Refus (en attente ou validé mais pas encore envoyé) : le montant est rendu au portefeuille. */
    public function reject(User $admin, string $id, string $reason): Withdrawal
    {
        return DB::transaction(function () use ($admin, $id, $reason) {
            $w = $this->lock($id);
            $this->guardNotOwn($admin, $w);
            if (! in_array($w->status, [Withdrawal::PENDING, Withdrawal::APPROVED], true)) {
                throw new WithdrawalException('Ce retrait ne peut plus être refusé.', 409, 'NOT_REJECTABLE');
            }

            $w->forceFill(['status' => Withdrawal::REJECTED, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'reject_reason' => $reason])->save();
            $this->refund($w, 'Retrait refusé');
            AuditLogger::log($admin, 'withdrawal.reject', 'withdrawal', $w->id, ['amount' => $w->amount, 'reason' => $reason]);
            $this->push->dispatchTo($w->user_id, 'Retrait refusé', "Votre retrait a été refusé : {$reason}. {$this->fcfa($w->amount)} sont remis sur votre portefeuille.", ['withdrawal_id' => $w->id]);

            return $w;
        });
    }

    private function refund(Withdrawal $w, string $description): void
    {
        // Référence propre au retrait : un remboursement ne peut être crédité qu'une fois
        $this->wallet->credit($w->user_id, $w->amount, 'withdrawal_refund', $description, "withdrawal:{$w->id}:refund", ['withdrawal_id' => $w->id]);
    }

    /** Un administrateur ne valide pas ses propres retraits. */
    private function guardNotOwn(User $admin, Withdrawal $w): void
    {
        if ($w->user_id === $admin->id) {
            throw new WithdrawalException('Un administrateur ne peut pas traiter son propre retrait.', 403, 'OWN_WITHDRAWAL');
        }
    }

    private function lock(string $id): Withdrawal
    {
        $w = Withdrawal::query()->whereKey($id)->lockForUpdate()->first();
        if (! $w) {
            throw new WithdrawalException('Retrait introuvable.', 404);
        }

        return $w;
    }

    private function fcfa(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
