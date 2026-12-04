<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartBubbleRequest extends FormRequest
{
    public function rules(): array
    {
        // Date de départ facultative (aujourd'hui par défaut), jamais dans le passé
        return ['start_date' => ['sometimes', 'date', 'after_or_equal:today']];
    }
}
