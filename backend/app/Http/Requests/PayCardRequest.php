<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayCardRequest extends FormRequest
{
    public function rules(): array
    {
        // Indice de la case (à partir de 0) que le client croit être la prochaine : protège du double appui
        return ['day_index' => ['required', 'integer', 'min:0', 'max:365']];
    }
}
