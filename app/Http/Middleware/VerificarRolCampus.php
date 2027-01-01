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

        foreach ($roles as $rol) {
            if (\App\Services\Seguridad\PermisosSesion::permite($user, $rol, 'campus')) {
                return $next($request);
            }
        }

        abort(403, 'Su cuenta no tiene permisos para acceder a esta sección del Campus.');
    }
}
