<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateBubbleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->name)) {
            $this->merge(['name' => trim($this->name)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'pot_amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'max_positions' => ['required', 'integer', 'min:2', 'max:'.config('tontine.bubble.max_positions')],
            'period_unit' => ['required', 'in:days,month'],
            'period_value' => ['required', 'integer', 'min:1', 'max:365'],
            'max_positions_per_member' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ];
    }
}
