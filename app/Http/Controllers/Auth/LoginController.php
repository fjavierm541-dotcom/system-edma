<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Seguridad\SesionInstitucional;
use App\Services\Seguridad\NormalizarCodigoEdmaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        app(SesionInstitucional::class)->ingresar('web', [
            'username' => $normalizador->ejecutar($credentials['username']),
            'password' => $credentials['password'],
            'activo' => true,
        ]);

        return redirect()->intended(route('portal.inicio'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        app(SesionInstitucional::class)->salir('web');

        return redirect()
            ->route('login')
            ->with('success', 'Sesión cerrada correctamente.');
    }
}
