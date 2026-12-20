<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCampus
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('campus')->check()) {
            if ($request->expectsJson()) {
                throw new AuthenticationException('Unauthenticated.', ['campus']);
            }

            if ($request->isMethod('GET') && $request->route()) {
                $request->session()->put('campus.url.intended', $request->getRequestUri());
            }

            return redirect()->route('campus.login');
        }

        return $next($request);
    }
}
