<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deposit extends Model
{
    use HasUuids;

    public const PENDING = 'pending';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';
    public const REVIEW = 'review'; // montant payé différent du montant demandé : à traiter par un admin

    protected $guarded = ['*']; // le statut ne change que par DepositService

    protected function casts(): array
    {
        return ['amount' => 'integer', 'credited_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
