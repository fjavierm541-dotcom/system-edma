<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarRolCampus
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::guard('campus')->user();

        abort_unless($user, 401);

        if (! $user->activo) {
            Auth::guard('campus')->logout();
            $request->session()->regenerate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('campus.login')
                ->with('error', 'Tu cuenta está desactivada. Comunícate con Administración.');
        }

        foreach ($roles as $rol) {
            if ($user->tieneRolActivo($rol)) {
                return $next($request);
            }
        }

        abort(403, 'Tu cuenta no tiene permisos para acceder a esta sección del Campus.');
    }
}
