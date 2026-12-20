<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ForzarCambioPasswordCampus
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('campus')->user();

        if (
            $user
            && $user->debe_cambiar_password
            && ! $request->routeIs('campus.password.*')
            && ! $request->routeIs('campus.logout')
        ) {
            return redirect()->route('campus.password.edit');
        }

        return $next($request);
    }
}
