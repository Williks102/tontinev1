<?php

namespace App\Http\Requests;

use App\Services\FeexPayService;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateWithdrawalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone')]);
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'network' => ['required', Rule::in(array_keys(FeexPayService::NETWORKS))],
            'phone' => ['required', 'regex:/^\+225\d{10}$/'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Numéro Mobile Money invalide (numéro ivoirien à 10 chiffres attendu).'];
    }
}
