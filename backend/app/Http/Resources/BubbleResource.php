<?php

namespace App\Http\Resources;

use App\Models\Bubble;
use App\Models\CycleContribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bulle vue par l'utilisateur connecté. Attend les relations `slots.user` et, si la bulle a démarré,
 * `cycles.beneficiary` et `cycles.contributions`. Jamais de téléphone ni de solde d'un autre membre.
 */
class BubbleResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $me = $request->user()->id;
        $slots = $this->slots;
        $mine = $slots->where('user_id', $me);
        $filled = $slots->count();
        $started = in_array($this->status, [Bubble::ACTIVE, Bubble::COMPLETED], true);
        $isMember = $mine->isNotEmpty();
        $perMemberRoom = min($this->max_positions_per_member - $mine->count(), $this->max_positions - $filled);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'pot_amount' => $this->pot_amount,
            'max_positions' => $this->max_positions,
            'filled_positions' => $filled,
            'contribution_amount' => $this->contribution_amount,
            'fee_amount' => $this->fee_amount,
            'per_position_amount' => $this->perPositionAmount(),
            'period_unit' => $this->period_unit,
            'period_value' => $this->period_value,
            'max_positions_per_member' => $this->max_positions_per_member,
            'start_date' => $this->start_date?->toIso8601String(),
            'current_cycle' => $this->current_cycle,
            'my_positions' => $mine->count(),
            'my_slot_numbers' => $mine->pluck('slot_number')->values(),
            'can_join' => $this->status === Bubble::FILLING && $perMemberRoom >= 1,
            'max_join_positions' => $this->status === Bubble::FILLING ? max(0, $perMemberRoom) : 0,
            'can_leave' => $isMember && in_array($this->status, [Bubble::FILLING, Bubble::READY], true),
            'members' => $isMember ? $slots->map(fn ($s) => [
                'slot_number' => $s->slot_number,
                'full_name' => $s->user->full_name,
                'is_me' => $s->user_id === $me,
                'has_received' => $s->has_received,
            ])->values() : [],
            'cycles' => $isMember && $started ? $this->cycles->map(function ($c) use ($me) {
                $mineContribution = $c->contributions->firstWhere('user_id', $me);

                return [
                    'cycle_number' => $c->cycle_number,
                    'beneficiary_name' => $c->beneficiary->full_name,
                    'is_mine' => $c->beneficiary_user_id === $me,
                    'opens_at' => $c->opens_at->toIso8601String(),
                    'due_at' => $c->due_at->toIso8601String(),
                    'status' => $c->status,
                    'is_open' => $c->opens_at->isPast(),
                    'collected' => $c->collected,
                    'paid_out' => $c->paid_out,
                    'my_amount' => $mineContribution?->total(),
                    'my_status' => $mineContribution?->status,
                    'can_pay' => $mineContribution?->status === CycleContribution::DUE && $c->opens_at->isPast(),
                ];
            })->values() : [],
        ];
    }
}
