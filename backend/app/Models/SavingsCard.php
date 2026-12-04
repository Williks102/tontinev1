<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsCard extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';
    public const COMPLETED = 'completed';

    protected $guarded = ['*']; // modifiée uniquement par CardService

    protected function casts(): array
    {
        return [
            'daily_amount' => 'integer',
            'total_days' => 'integer',
            'commission_amount' => 'integer',
            'payout_amount' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CardPayment::class, 'card_id');
    }
}
