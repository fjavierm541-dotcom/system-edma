<?php

namespace App\Http\Requests\Campus;

use Illuminate\Foundation\Http\FormRequest;

class ReordenarAulaSeccionesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'secciones' => ['required', 'array', 'min:1'],
            'secciones.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
