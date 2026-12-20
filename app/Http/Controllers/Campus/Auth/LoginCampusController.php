<?php

namespace App\Http\Controllers\Campus\Auth;

use App\Http\Controllers\Controller;
use App\Services\Seguridad\NormalizarCodigoEdmaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginCampusController extends Controller
{
    public function create(): View
    {
        return view('campus.auth.login');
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

        $guard = Auth::guard('campus');

        if (! $guard->attempt([
            'username' => $normalizador->ejecutar($credentials['username']),
            'password' => $credentials['password'],
            'activo' => true,
        ])) {
            throw ValidationException::withMessages([
                'username' => 'El código EDMA o la contraseña son incorrectos.',
            ]);
        }

        $user = $guard->user();

        if (! $user->tieneRolActivo('Docente') && ! $user->tieneRolActivo('Estudiante')) {
            $guard->logout();

            throw ValidationException::withMessages([
                'username' => 'Esta cuenta no tiene acceso habilitado a EDMA Campus.',
            ]);
        }

        $request->session()->regenerate();

        $user->update([
            'ultimo_acceso_at' => now(),
        ]);

        $request->session()->put('password_hash_campus', $user->getAuthPassword());

        $destino = $request->session()->pull(
            'campus.url.intended',
            route('campus.inicio')
        );

        return redirect()->to($destino);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('campus')->logout();
        $request->session()->forget('password_hash_campus');

        // Rotar la sesión preserva la autenticación del guard web (Portal).
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('campus.login')
            ->with('success', 'Sesión del Campus cerrada correctamente.');
    }
}
