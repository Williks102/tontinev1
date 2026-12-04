<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinBubbleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['positions' => ['sometimes', 'integer', 'min:1', 'max:10']];
    }
}
