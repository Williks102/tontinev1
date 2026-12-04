<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ligne du journal du portefeuille. Immuable : la base interdit toute modification ou suppression. */
class WalletTransaction extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['*']; // créée uniquement par WalletService

    protected function casts(): array
    {
        return ['amount' => 'integer', 'balance_after' => 'integer', 'meta' => 'array'];
    }
}
