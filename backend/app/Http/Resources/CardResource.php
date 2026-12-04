<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Carte avec sa progression. Attend les attributs `paid_count` et `paid_total` (withCount / withSum),
 * et éventuellement la relation `payments` chargée pour détailler les cases cotisées.
 */
class CardResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $paidCount = (int) $this->paid_count;
        $paidTotal = (int) $this->paid_total;
        $active = $this->status === 'active';
        $complete = $paidCount >= $this->total_days;
        $early = (bool) config('tontine.card.early_withdrawal');

        // Montants qui seraient versés si l'on retirait maintenant (une cotisation de commission)
        $commission = min($this->daily_amount, $paidTotal);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'daily_amount' => $this->daily_amount,
            'total_days' => $this->total_days,
            'status' => $this->status,
            'paid_count' => $paidCount,
            'paid_total' => $paidTotal,
            // Indice de la prochaine case à cotiser ; null si la carte est complète ou clôturée
            'next_day_index' => $active && ! $complete ? $paidCount : null,
            'can_withdraw' => $active && $paidCount > 0 && ($complete || $early),
            'commission' => $active ? $commission : $this->commission_amount,
            'payout' => $active ? $paidTotal - $commission : $this->payout_amount,
            'paid_days' => $this->whenLoaded('payments', fn () => $this->payments->pluck('day_index')->sort()->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
