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

        // Jours de retard : le jour 1 est dû le jour de la création, puis un jour de plus chaque jour (jamais plus que la carte)
        $dueByNow = min($this->total_days, (int) $this->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1);
        $daysBehind = $active ? max(0, $dueByNow - $paidCount) : 0;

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
            // Rattrapage : nombre de jours manqués et somme pour les cotiser tous en un paiement
            'days_behind' => $daysBehind,
            'catch_up_amount' => $daysBehind * $this->daily_amount,
            'can_withdraw' => $active && $paidCount > 0 && ($complete || $early),
            'commission' => $active ? $commission : $this->commission_amount,
            'payout' => $active ? $paidTotal - $commission : $this->payout_amount,
            'paid_days' => $this->whenLoaded('payments', fn () => $this->payments->pluck('day_index')->sort()->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
