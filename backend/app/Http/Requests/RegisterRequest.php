<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => Phone::normalize($this->input('phone')) ?? $this->input('phone'),
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'referral_code' => $this->filled('referral_code') ? strtoupper(trim((string) $this->input('referral_code'))) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+225\d{10}$/', 'unique:users,phone'],
            'email' => ['nullable', 'email:rfc', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers(), 'max:72'],
            'referral_code' => ['nullable', 'string', 'exists:users,referral_code'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Numéro de téléphone invalide (numéro ivoirien à 10 chiffres attendu).',
            'phone.unique' => 'Ce numéro est déjà utilisé.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'referral_code.exists' => 'Code de parrainage inconnu.',
        ];
    }
}
