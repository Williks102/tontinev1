<?php

namespace App\Http\Requests;

use App\Services\DepositService;
use App\Services\FeexPayService;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateDepositRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'provider' => $this->input('provider') ?: (app(DepositService::class)->availableProviders()[0] ?? null),
            'phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone'),
        ]);
    }

    public function rules(): array
    {
        $isFeexPay = $this->input('provider') === 'feexpay';

        return [
            'amount' => ['required', 'integer', 'min:'.config('tontine.deposit_min'), 'max:'.config('tontine.deposit_max')],
            'provider' => ['required', Rule::in(app(DepositService::class)->availableProviders())],
            // FeexPay : push USSD sur un numéro Mobile Money ; Paystack : paiement sur sa propre page
            'network' => [Rule::requiredIf($isFeexPay), 'nullable', Rule::in(array_keys(FeexPayService::NETWORKS))],
            'phone' => [Rule::requiredIf($isFeexPay), 'nullable', 'regex:/^\+225\d{10}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'Le montant minimum est de :min FCFA.',
            'amount.max' => 'Le montant maximum est de :max FCFA.',
            'provider.in' => "Ce moyen de paiement n'est pas disponible.",
            'phone.regex' => 'Numéro Mobile Money invalide (numéro ivoirien à 10 chiffres attendu).',
        ];
    }
}
