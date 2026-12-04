<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepositResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'network' => $this->network,
            'amount' => $this->amount,
            'status' => $this->status,
            // Lien à ouvrir pour finaliser le paiement (Paystack, Wave, Orange) ; null pour un push USSD
            'payment_url' => $this->payment_url,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
