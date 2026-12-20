<?php

namespace App\Http\Controllers\Campus\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class CambiarPasswordCampusController extends Controller
{
    public function edit(): View
    {
        return view('campus.auth.cambiar-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => [
                'required', 'string', 'min:8', 'confirmed',
                'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/',
                'regex:/[@$!%*?&.#_\-]/',
            ],
        ], [
            'password.required' => 'Ingrese una nueva contraseña.',
            'password.min' => 'La contraseña debe contener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas ingresadas no coinciden.',
            'password.regex' => 'La contraseña debe incluir mayúscula, minúscula, número y carácter especial.',
        ]);

        $user = Auth::guard('campus')->user();
        abort_unless($user, 401);

        $nuevaPassword = (string) $request->input('password');

        if (Hash::check($nuevaPassword, $user->getAuthPassword())) {
            return back()->withErrors([
                'password' => 'La nueva contraseña debe ser diferente a la contraseña temporal.',
            ]);
        }

        $user->update([
            'password' => $nuevaPassword,
            'debe_cambiar_password' => false,
        ]);

        Auth::guard('campus')->login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('campus.inicio')
            ->with('success', 'Tu contraseña fue actualizada correctamente.');
    }
}
