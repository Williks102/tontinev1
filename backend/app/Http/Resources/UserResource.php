<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Représentation d'un utilisateur pour lui-même. Jamais de mot de passe ni de champ interne. */
class UserResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'email' => $this->email,
            'role' => $this->role,
            'balance' => $this->balance,
            'referral_code' => $this->referral_code,
            'identity_status' => $this->identity_status,
            'phone_verified' => $this->phone_verified_at !== null,
            'mfa_enabled' => $this->totp_enabled_at !== null,
        ];
    }
}
