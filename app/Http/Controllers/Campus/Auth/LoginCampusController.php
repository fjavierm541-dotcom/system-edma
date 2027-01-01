<?php

namespace App\Http\Controllers\Campus\Auth;

use App\Http\Controllers\Controller;
use App\Services\Seguridad\NormalizarCodigoEdmaService;
use App\Services\Seguridad\SesionInstitucional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        app(SesionInstitucional::class)->ingresar('campus', [
            'username' => $normalizador->ejecutar($credentials['username']),
            'password' => $credentials['password'],
            'activo' => true,
        ]);

        $destino = $request->session()->pull(
            'campus.url.intended',
            route('campus.inicio')
        );

        return redirect()->to($destino);
    }

    public function destroy(Request $request): RedirectResponse
    {
        app(SesionInstitucional::class)->salir('campus');

        return redirect()
            ->route('campus.login')
            ->with('success', 'Sesión del Campus cerrada correctamente.');
    }
}
