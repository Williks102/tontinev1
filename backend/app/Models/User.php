<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

// Le rôle, le solde et le statut ne sont volontairement PAS assignables en masse :
// ils ne se modifient que par du code serveur explicite (jamais depuis une requête).
#[Fillable(['full_name', 'phone', 'email', 'password_hash', 'referral_code', 'referred_by'])]
#[Hidden(['password_hash', 'totp_secret', 'totp_last_step'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids;

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'is_banned' => 'boolean',
            'phone_verified_at' => 'datetime',
            'password_hash' => 'hashed',
            'totp_secret' => 'encrypted',
            'totp_enabled_at' => 'datetime',
        ];
    }
}
