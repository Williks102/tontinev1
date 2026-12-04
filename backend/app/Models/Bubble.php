<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bubble extends Model
{
    use HasUuids;

    public const FILLING = 'filling';
    public const READY = 'ready';
    public const ACTIVE = 'active';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['*']; // modifiée uniquement par BubbleService / CycleService

    protected function casts(): array
    {
        return [
            'pot_amount' => 'integer',
            'max_positions' => 'integer',
            'contribution_amount' => 'integer',
            'fee_amount' => 'integer',
            'commission_bps' => 'integer',
            'period_value' => 'integer',
            'max_positions_per_member' => 'integer',
            'current_cycle' => 'integer',
            'start_date' => 'datetime',
        ];
    }

    /** Ce que paie une position à chaque tour : cotisation + commission. */
    public function perPositionAmount(): int
    {
        return $this->contribution_amount + $this->fee_amount;
    }

    public function slots(): HasMany
    {
        return $this->hasMany(BubbleSlot::class)->orderBy('slot_number');
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(BubbleCycle::class)->orderBy('cycle_number');
    }
}
