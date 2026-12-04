<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WithdrawalResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $admin = $request->user()?->isAdmin() && $request->is('api/admin/*');

        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'network' => $this->network,
            'phone' => $this->phone, // numéro de destination saisi par le propriétaire du retrait
            'status' => $this->status,
            'can_cancel' => $this->status === 'pending',
            'reject_reason' => $this->reject_reason,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            $this->mergeWhen($admin, fn () => [
                'user' => ['id' => $this->user->id, 'full_name' => $this->user->full_name],
                'payout_reference' => $this->payout_reference,
            ]),
        ];
    }
}
