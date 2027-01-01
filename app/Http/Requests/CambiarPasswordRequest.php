<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CambiarPasswordRequest extends FormRequest
{
    public function validationData(): array
    {
        return ($this->isJson() ? $this->json() : $this->request)->all();
    }

    public function rules(): array
    {
        $guard = $this->routeIs('campus.password.update') ? 'campus' : 'web';

        return [
            'current_password' => [$this->user($guard)->debe_cambiar_password ? 'exclude' : 'required', 'string'],
            'password' => [
                'bail', 'required', 'string', 'min:8', 'confirmed', 'not_regex:/\x00/',
                'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[@$!%*?&.#_\-]/',
            ],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Ingrese su contraseña actual.',
            'password.required' => 'Ingrese una nueva contraseña.',
            'password_confirmation.required' => 'Confirme su nueva contraseña.',
            'password.min' => 'Use al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas ingresadas no coinciden.',
            'password.regex' => 'Incluya mayúscula, minúscula, número y uno de los símbolos indicados.',
            'password.not_regex' => 'La contraseña contiene un carácter no permitido.',
            'string' => 'Ingrese la contraseña como texto.',
        ];
    }
}
