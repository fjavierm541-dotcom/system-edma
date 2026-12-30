<?php

namespace App\Http\Middleware;

use App\Services\Portal\AccesoPortal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class VerificarAccesoPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        // credential.current:web ya actualizó la cuenta desde la base.
        $guard = Auth::guard('web');
        $inicio = AccesoPortal::inicio($guard->user());

        if ($inicio !== null) {
            $request->attributes->set('portal.inicio', $inicio);

            return $next($request);
        }

        // La sesión Laravel también puede contener una identidad de Campus.
        $guard->logoutCurrentDevice();
        $request->session()->forget(['password_hash_web', 'url.intended']);
        $request->session()->regenerate();

        $mensaje = 'Tu cuenta ya no tiene acceso al Portal EDMA. Comunícate con Administración.';

        return $request->expectsJson()
            ? response()->json(['message' => $mensaje], 401)
            : redirect()->route('login')->with('error', $mensaje);
    }
}
