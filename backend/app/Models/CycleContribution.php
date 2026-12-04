<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CycleContribution extends Model
{
    use HasUuids;

    public const DUE = 'due';
    public const PAID = 'paid';
    public const PAID_LATE = 'paid_late';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['positions' => 'integer', 'base_amount' => 'integer', 'fee_amount' => 'integer', 'paid_at' => 'datetime'];
    }

    /** Montant total dû par le membre pour ce tour. */
    public function total(): int
    {
        return $this->base_amount + $this->fee_amount;
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(BubbleCycle::class, 'cycle_id');
    }
}
