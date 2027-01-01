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
        $inicio = AccesoPortal::inicio(Auth::guard('web')->user());
        abort_unless($inicio, 403);
        $request->attributes->set('portal.inicio', $inicio);

        return $next($request);
    }
}
