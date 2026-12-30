<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Portal\AccesoPortal;
use App\Services\Seguridad\NormalizarCodigoEdmaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(
        Request $request,
        NormalizarCodigoEdmaService $normalizador
    ): RedirectResponse {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'Ingrese su código EDMA.',
            'password.required' => 'Ingrese su contraseña.',
        ]);

        if (! Auth::guard('web')->attemptWhen([
            'username' => $normalizador->ejecutar($credentials['username']),
            'password' => $credentials['password'],
            'activo' => true,
        ], fn ($usuario) => AccesoPortal::inicio($usuario) !== null)) {
            throw ValidationException::withMessages([
                'username' => 'El código EDMA o la contraseña son incorrectos.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::guard('web')->user();

        $user->update([
            'ultimo_acceso_at' => now(),
        ]);

        $request->session()->put('password_hash_web', $user->getAuthPassword());

        return redirect()->intended(route('portal.inicio'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->forget('password_hash_web');

        // Rotar la sesión preserva la autenticación del guard Campus.
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('success', 'Sesión cerrada correctamente.');
    }
}
