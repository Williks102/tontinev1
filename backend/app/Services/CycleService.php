<?php

namespace App\Services;

use App\Exceptions\BubbleException;
use App\Exceptions\InsufficientFundsException;
use App\Models\Bubble;
use App\Models\BubbleCycle;
use App\Models\BubbleSlot;
use App\Models\CycleContribution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Argent d'une bulle active (SPEC.md §3.4 et §3.5).
 *
 *  - Un membre cotise un tour : débit de (cotisation + commission) × positions. La commission reste à la plateforme.
 *  - À l'échéance, le preneur reçoit ce qui a été réellement encaissé, jamais plus : la plateforme n'avance rien.
 *  - Une cotisation en retard est transmise au preneur dès qu'elle arrive.
 *  - Quand un preneur a lui-même des cotisations en retard sur des tours déjà clos, elles sont prélevées sur sa cagnotte
 *    (de la plus ancienne à la plus récente, uniquement si la dette entière est couverte) et transmises aux preneurs concernés.
 *
 * Verrou : la bulle d'abord, toujours. Toutes les opérations d'une même bulle sont donc sérialisées, ce qui rend la
 * clôture idempotente et interdit qu'une cotisation tardive croise une clôture.
 */
class CycleService
{
    public function __construct(private WalletService $wallet, private PushNotifier $push) {}

    public function pay(User $user, string $bubbleId, int $cycleNumber): CycleContribution
    {
        return DB::transaction(function () use ($user, $bubbleId, $cycleNumber) {
            $bubble = $this->lockBubble($bubbleId);

            if (! in_array($bubble->status, [Bubble::ACTIVE, Bubble::COMPLETED], true)) {
                throw new BubbleException('Cette bulle n\'a pas démarré.', 409);
            }

            $cycle = BubbleCycle::query()->where('bubble_id', $bubble->id)->where('cycle_number', $cycleNumber)->lockForUpdate()->first();
            if (! $cycle) {
                throw new BubbleException('Tour introuvable.', 404);
            }
            if ($cycle->opens_at->isFuture()) {
                throw new BubbleException('Ce tour n\'est pas encore ouvert.', 409, 'CYCLE_NOT_OPEN');
            }

            $contribution = CycleContribution::query()->where('cycle_id', $cycle->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $contribution) {
                throw new BubbleException('Vous ne participez pas à cette bulle.', 404);
            }
            if ($contribution->status !== CycleContribution::DUE) {
                throw new BubbleException('Vous avez déjà cotisé pour ce tour.', 409, 'ALREADY_PAID');
            }

            try {
                $this->wallet->debit($user->id, $contribution->total(), 'bubble_contribution',
                    "Cotisation bulle « {$bubble->name} », tour {$cycle->cycle_number}",
                    "bubble:{$cycle->id}:{$user->id}:contribution",
                    ['bubble_id' => $bubble->id, 'cycle' => $cycle->cycle_number, 'fee' => $contribution->fee_amount]);
            } catch (InsufficientFundsException) {
                throw new BubbleException('Solde insuffisant : rechargez votre portefeuille.', 422, 'INSUFFICIENT_BALANCE');
            }

            $contribution->paid_at = now();
            $cycle->collected += $contribution->base_amount;

            if ($cycle->isClosed()) {
                // Tour déjà clos : le preneur reçoit tout de suite cette part
                $contribution->status = CycleContribution::PAID_LATE;
                $this->forward($bubble, $cycle, $contribution);
            } else {
                $contribution->status = CycleContribution::PAID;
            }

            $contribution->save();
            $cycle->save();

            return $contribution;
        });
    }

    /** Clôture tous les tours échus. Appelée par le planificateur ; sans danger si elle est rejouée. */
    public function closeAllDue(): int
    {
        $closed = 0;
        $bubbleIds = BubbleCycle::query()->where('status', BubbleCycle::PENDING)->where('due_at', '<=', now())->distinct()->pluck('bubble_id');

        foreach ($bubbleIds as $bubbleId) {
            $closed += $this->closeDue($bubbleId);
        }

        return $closed;
    }

    /** Clôture les tours échus d'une bulle (aussi appelée à la consultation, pour ne pas dépendre du seul planificateur). */
    public function closeDue(string $bubbleId): int
    {
        return DB::transaction(function () use ($bubbleId) {
            $this->lockBubble($bubbleId);

            $numbers = BubbleCycle::query()->where('bubble_id', $bubbleId)->where('status', BubbleCycle::PENDING)
                ->where('due_at', '<=', now())->orderBy('cycle_number')->pluck('cycle_number');

            $n = 0;
            foreach ($numbers as $number) {
                $n += $this->closeLocked($bubbleId, $number) ? 1 : 0;
            }

            return $n;
        });
    }

    /** Clôture manuelle d'un tour déjà ouvert (administrateur). Retourne false s'il était déjà clos. */
    public function close(string $bubbleId, int $cycleNumber): bool
    {
        return DB::transaction(function () use ($bubbleId, $cycleNumber) {
            $this->lockBubble($bubbleId);

            $cycle = BubbleCycle::query()->where('bubble_id', $bubbleId)->where('cycle_number', $cycleNumber)->first();
            if (! $cycle) {
                throw new BubbleException('Tour introuvable.', 404);
            }
            if ($cycle->opens_at->isFuture()) {
                throw new BubbleException('Ce tour n\'est pas encore ouvert.', 409);
            }

            return $this->closeLocked($bubbleId, $cycleNumber);
        });
    }

    /** La bulle est déjà verrouillée par l'appelant. */
    private function closeLocked(string $bubbleId, int $cycleNumber): bool
    {
        $cycle = BubbleCycle::query()->where('bubble_id', $bubbleId)->where('cycle_number', $cycleNumber)->lockForUpdate()->firstOrFail();

        if ($cycle->isClosed()) {
            return false; // idempotence : statut vérifié sous verrou
        }

        $bubble = Bubble::query()->findOrFail($bubbleId);

        // Versement = ce qui a été réellement encaissé pour ce tour, jamais plus que la cagnotte
        $payout = min($cycle->collected, $bubble->pot_amount);
        $cycle->status = $payout >= $bubble->pot_amount ? BubbleCycle::PAID : BubbleCycle::PAID_PARTIAL;
        $cycle->paid_out_at = now();

        if ($payout > 0) {
            $this->wallet->credit($cycle->beneficiary_user_id, $payout, 'bubble_payout',
                "Cagnotte bulle « {$bubble->name} », tour {$cycle->cycle_number}",
                "bubble:{$cycle->id}:payout", ['bubble_id' => $bubble->id, 'cycle' => $cycle->cycle_number]);
            $cycle->paid_out = $payout;
            $this->push->dispatchTo($cycle->beneficiary_user_id, "C'est votre tour !", number_format($payout, 0, ',', ' ')." FCFA ont été versés sur votre portefeuille (bulle « {$bubble->name} »).", ['bubble_id' => $bubble->id]);
            $this->settleArrears($bubble, $cycle, $payout);
        }

        $cycle->save();
        BubbleSlot::query()->whereKey($cycle->slot_id)->update(['has_received' => true]);

        $next = BubbleCycle::query()->where('bubble_id', $bubbleId)->where('status', BubbleCycle::PENDING)->min('cycle_number');
        if ($next === null) {
            $bubble->status = Bubble::COMPLETED;
        } else {
            $bubble->current_cycle = $next;
        }
        $bubble->save();

        return true;
    }

    /**
     * Le preneur doit des cotisations sur des tours déjà clos : elles sont prélevées sur cette cagnotte, de la plus
     * ancienne à la plus récente, et seulement si la dette entière est couverte (jamais de solde négatif ni de dette partielle).
     */
    private function settleArrears(Bubble $bubble, BubbleCycle $current, int $available): void
    {
        $debts = CycleContribution::query()
            ->join('bubble_cycles as bc', 'bc.id', '=', 'cycle_contributions.cycle_id')
            ->where('bc.bubble_id', $bubble->id)
            ->where('cycle_contributions.user_id', $current->beneficiary_user_id)
            ->where('cycle_contributions.status', CycleContribution::DUE)
            ->where('bc.status', '!=', BubbleCycle::PENDING)
            ->where('bc.id', '!=', $current->id)
            ->orderBy('bc.cycle_number')
            ->select('cycle_contributions.*')
            ->lockForUpdate()
            ->get();

        foreach ($debts as $debt) {
            $total = $debt->total();
            if ($total > $available) {
                break; // dette entière non couverte : on s'arrête, jamais de prélèvement partiel
            }

            $earlier = BubbleCycle::query()->whereKey($debt->cycle_id)->lockForUpdate()->firstOrFail();

            $this->wallet->debit($debt->user_id, $total, 'bubble_arrears',
                "Arriéré bulle « {$bubble->name} », tour {$earlier->cycle_number}",
                "bubble:{$earlier->id}:{$debt->user_id}:contribution",
                ['bubble_id' => $bubble->id, 'cycle' => $earlier->cycle_number, 'fee' => $debt->fee_amount]);
            $available -= $total;

            $debt->status = CycleContribution::PAID_LATE;
            $debt->paid_at = now();
            $debt->save();

            $earlier->collected += $debt->base_amount;
            $this->forward($bubble, $earlier, $debt);
            $earlier->save();
        }
    }

    /** Transmet au preneur d'un tour clos une cotisation arrivée en retard. La commission, elle, reste à la plateforme. */
    private function forward(Bubble $bubble, BubbleCycle $cycle, CycleContribution $contribution): void
    {
        // Référence propre à la cotisation : rejouée, elle ne crédite pas deux fois
        $this->wallet->credit($cycle->beneficiary_user_id, $contribution->base_amount, 'bubble_late_payout',
            "Cotisation tardive bulle « {$bubble->name} », tour {$cycle->cycle_number}",
            "bubble:late:{$contribution->id}", ['bubble_id' => $bubble->id, 'cycle' => $cycle->cycle_number]);

        $cycle->paid_out += $contribution->base_amount;
        if ($cycle->paid_out >= $bubble->pot_amount) {
            $cycle->status = BubbleCycle::PAID;
        }
    }

    private function lockBubble(string $bubbleId): Bubble
    {
        $bubble = Bubble::query()->whereKey($bubbleId)->lockForUpdate()->first();
        if (! $bubble) {
            throw new BubbleException('Bulle introuvable.', 404);
        }

        return $bubble;
    }
}
