<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewWithdrawalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'string', 'min:3', 'max:255'],
            'payout_reference' => ['sometimes', 'string', 'min:3', 'max:100'],
        ];
    }
}
