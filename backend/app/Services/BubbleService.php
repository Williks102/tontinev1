<?php

namespace App\Services;

use App\Exceptions\BubbleException;
use App\Models\Bubble;
use App\Models\BubbleCycle;
use App\Models\BubbleSlot;
use App\Models\CycleContribution;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'une bulle avant et au démarrage (SPEC.md §3) : création, adhésion, sortie AVANT le go, go, annulation.
 * Aucun argent ne bouge ici : les cotisations ne sont débitées qu'à la cotisation d'un tour (CycleService).
 *
 * Le départ d'un membre en cours de bulle n'est volontairement pas géré (règle en attente de la cliente, SPEC.md §8).
 */
class BubbleService
{
    public function create(User $admin, string $name, int $potAmount, int $maxPositions, string $periodUnit, int $periodValue, ?int $maxPerMember = null): Bubble
    {
        $cfg = config('tontine.bubble');
        $maxPerMember ??= $cfg['max_positions_per_member'];

        if ($maxPositions < 2 || $maxPositions > $cfg['max_positions']) {
            throw new BubbleException("Le nombre de positions doit être compris entre 2 et {$cfg['max_positions']}.");
        }
        if ($potAmount % $maxPositions !== 0) {
            throw new BubbleException('La cagnotte doit se diviser exactement entre les positions.');
        }
        $contribution = intdiv($potAmount, $maxPositions);
        if ($contribution < $cfg['min_contribution']) {
            throw new BubbleException('La cotisation par position doit être d\'au moins '.number_format($cfg['min_contribution'], 0, ',', ' ').' FCFA.');
        }
        if (! in_array($periodUnit, ['days', 'month'], true) || $periodValue < 1) {
            throw new BubbleException('La périodicité est invalide.');
        }

        // Commission arrondie à l'entier le plus proche, calculée une fois et stockée : elle ne change plus ensuite
        $fee = intdiv($contribution * $cfg['commission_bps'] + 5000, 10000);

        $bubble = new Bubble;
        $bubble->forceFill([
            'name' => $name,
            'pot_amount' => $potAmount,
            'max_positions' => $maxPositions,
            'contribution_amount' => $contribution,
            'fee_amount' => $fee,
            'commission_bps' => $cfg['commission_bps'],
            'period_unit' => $periodUnit,
            'period_value' => $periodValue,
            'max_positions_per_member' => max(1, $maxPerMember),
            'status' => Bubble::FILLING,
            'created_by' => $admin->id,
        ])->save();

        return $bubble;
    }

    /** Prend $positions positions ; l'ordre de passage est l'ordre d'arrivée. */
    public function join(User $user, string $bubbleId, int $positions): Bubble
    {
        return DB::transaction(function () use ($user, $bubbleId, $positions) {
            $bubble = $this->lock($bubbleId);

            if ($bubble->status !== Bubble::FILLING) {
                throw new BubbleException($bubble->status === Bubble::READY
                    ? 'Cette bulle est complète.'
                    : 'Cette bulle n\'accepte plus de nouveaux membres.');
            }

            $taken = BubbleSlot::query()->where('bubble_id', $bubble->id)->count();
            $mine = BubbleSlot::query()->where('bubble_id', $bubble->id)->where('user_id', $user->id)->count();
            $allowed = min($bubble->max_positions_per_member - $mine, $bubble->max_positions - $taken);

            if ($positions < 1 || $positions > $allowed) {
                throw new BubbleException($allowed < 1
                    ? "Vous avez déjà le maximum de positions ({$bubble->max_positions_per_member}) dans cette bulle."
                    : "Vous pouvez prendre au plus {$allowed} position(s).");
            }

            for ($i = 1; $i <= $positions; $i++) {
                $slot = new BubbleSlot;
                $slot->forceFill(['bubble_id' => $bubble->id, 'user_id' => $user->id, 'slot_number' => $taken + $i])->save();
            }

            if ($taken + $positions >= $bubble->max_positions) {
                $bubble->status = Bubble::READY;
                $bubble->save();
            }

            return $bubble;
        });
    }

    /** Sortie avant le go : rien n'a été débité, donc rien à rembourser. Les positions suivantes remontent. */
    public function leave(User $user, string $bubbleId): Bubble
    {
        return DB::transaction(function () use ($user, $bubbleId) {
            $bubble = $this->lock($bubbleId);

            if (! in_array($bubble->status, [Bubble::FILLING, Bubble::READY], true)) {
                throw new BubbleException('La bulle a démarré : vous ne pouvez plus la quitter.', 409, 'BUBBLE_STARTED');
            }

            $deleted = BubbleSlot::query()->where('bubble_id', $bubble->id)->where('user_id', $user->id)->delete();
            if ($deleted === 0) {
                throw new BubbleException('Vous ne participez pas à cette bulle.', 404);
            }

            // Renumérotation par ordre croissant : la place visée est toujours libre au moment du déplacement
            $number = 0;
            foreach (BubbleSlot::query()->where('bubble_id', $bubble->id)->orderBy('slot_number')->get() as $slot) {
                $number++;
                if ($slot->slot_number !== $number) {
                    $slot->slot_number = $number;
                    $slot->save();
                }
            }

            $bubble->status = Bubble::FILLING;
            $bubble->save();

            return $bubble;
        });
    }

    /** Go de l'administrateur : la bulle doit être complète. Crée les tours et ce que chacun doit pour chacun. */
    public function start(string $bubbleId, ?CarbonInterface $startDate = null): Bubble
    {
        return DB::transaction(function () use ($bubbleId, $startDate) {
            $bubble = $this->lock($bubbleId);

            if ($bubble->status !== Bubble::READY) {
                throw new BubbleException($bubble->status === Bubble::FILLING
                    ? 'La bulle n\'est pas complète : le go n\'est possible que lorsque toutes les positions sont prises.'
                    : 'Cette bulle a déjà démarré ou est clôturée.', 409);
            }

            $start = $startDate ? Carbon::instance($startDate) : now();
            $slots = BubbleSlot::query()->where('bubble_id', $bubble->id)->orderBy('slot_number')->get();

            $members = $slots->groupBy('user_id')->map->count();

            foreach ($slots as $slot) {
                $k = $slot->slot_number;
                $cycle = new BubbleCycle;
                $cycle->forceFill([
                    'bubble_id' => $bubble->id,
                    'cycle_number' => $k,
                    'beneficiary_user_id' => $slot->user_id,
                    'slot_id' => $slot->id,
                    'opens_at' => $this->offset($start, $bubble, $k - 1),
                    'due_at' => $this->offset($start, $bubble, $k),
                    'status' => BubbleCycle::PENDING,
                ])->save();

                foreach ($members as $userId => $positions) {
                    $c = new CycleContribution;
                    $c->forceFill([
                        'cycle_id' => $cycle->id,
                        'user_id' => $userId,
                        'positions' => $positions,
                        'base_amount' => $bubble->contribution_amount * $positions,
                        'fee_amount' => $bubble->fee_amount * $positions,
                        'status' => CycleContribution::DUE,
                    ])->save();
                }
            }

            $bubble->status = Bubble::ACTIVE;
            $bubble->start_date = $start;
            $bubble->current_cycle = 1;
            $bubble->save();

            return $bubble;
        });
    }

    /** Annulation avant le go uniquement : rien n'a été encaissé, donc rien à rendre. */
    public function cancel(string $bubbleId): Bubble
    {
        return DB::transaction(function () use ($bubbleId) {
            $bubble = $this->lock($bubbleId);

            if (! in_array($bubble->status, [Bubble::FILLING, Bubble::READY], true)) {
                throw new BubbleException('Une bulle démarrée ne peut pas être annulée.', 409);
            }

            $bubble->status = Bubble::CANCELLED;
            $bubble->save();

            return $bubble;
        });
    }

    private function offset(Carbon $start, Bubble $bubble, int $periods): Carbon
    {
        // Toujours calculé depuis la date de départ (pas de dérive d'un mois à l'autre, 31 janvier → 28 février → 31 mars)
        $n = $periods * $bubble->period_value;

        return $bubble->period_unit === 'month' ? $start->copy()->addMonthsNoOverflow($n) : $start->copy()->addDays($n);
    }

    private function lock(string $bubbleId): Bubble
    {
        $bubble = Bubble::query()->whereKey($bubbleId)->lockForUpdate()->first();

        if (! $bubble) {
            throw new BubbleException('Bulle introuvable.', 404);
        }

        return $bubble;
    }
}
