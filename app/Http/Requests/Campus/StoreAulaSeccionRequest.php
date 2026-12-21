<?php

namespace App\Http\Requests\Campus;

use Illuminate\Foundation\Http\FormRequest;

class StoreAulaSeccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'titulo' => is_string($this->titulo) ? trim(preg_replace('/\s+/u', ' ', $this->titulo)) : $this->titulo,
            'descripcion' => is_string($this->descripcion) && trim($this->descripcion) !== ''
                ? trim($this->descripcion)
                : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:16000'],
        ];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'Ingresa el título de la sección.',
            'titulo.max' => 'El título no puede superar los 150 caracteres.',
            'descripcion.max' => 'La descripción es demasiado extensa.',
        ];
    }
}
