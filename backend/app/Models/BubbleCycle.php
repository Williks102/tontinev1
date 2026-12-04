<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BubbleCycle extends Model
{
    use HasUuids;

    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const PAID_PARTIAL = 'paid_partial';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'cycle_number' => 'integer',
            'collected' => 'integer',
            'paid_out' => 'integer',
            'opens_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_out_at' => 'datetime',
        ];
    }

    public function bubble(): BelongsTo
    {
        return $this->belongsTo(Bubble::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(BubbleSlot::class, 'slot_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(CycleContribution::class, 'cycle_id');
    }

    public function isClosed(): bool
    {
        return $this->status !== self::PENDING;
    }
}
