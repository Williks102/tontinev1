<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateCardRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['title' => is_string($this->input('title')) ? trim($this->input('title')) : $this->input('title')]);
    }

    public function rules(): array
    {
        $card = config('tontine.card');

        return [
            'title' => ['required', 'string', 'min:2', 'max:60'],
            'daily_amount' => ['required', 'integer', 'min:'.$card['daily_min'], 'max:'.$card['daily_max']],
            'total_days' => ['required', 'integer', 'min:'.$card['days_min'], 'max:'.$card['days_max']],
        ];
    }

    public function messages(): array
    {
        return [
            'daily_amount.min' => 'La cotisation minimum est de :min FCFA.',
            'daily_amount.max' => 'La cotisation maximum est de :max FCFA.',
            'total_days.min' => 'Une carte compte au moins :min jours.',
            'total_days.max' => 'Une carte compte au plus :max jours.',
        ];
    }
}
