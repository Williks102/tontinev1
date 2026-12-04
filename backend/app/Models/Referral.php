<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Referral extends Model
{
    use HasUuids;

    public const PENDING = 'pending';
    public const REWARDED = 'rewarded';
    public const SKIPPED = 'skipped';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['referrer_bonus' => 'integer', 'referee_bonus' => 'integer', 'rewarded_at' => 'datetime'];
    }

    public function referee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referee_id');
    }
}
