<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarCredencialVigente
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $auth = Auth::guard($guard);
        $user = $auth->user();

        if (! $user) {
            return $next($request);
        }

        // La base es la autoridad ante cambios realizados por otro guard,
        // otra sesión o un proceso administrativo.
        $user->refresh();

        $sessionKey = "password_hash_{$guard}";
        $passwordHash = $user->getAuthPassword();
        $storedHash = $request->session()->get($sessionKey);

        if ($storedHash !== null && ! hash_equals($passwordHash, $storedHash)) {
            $auth->logoutCurrentDevice();
            $request->session()->forget($sessionKey);
            $request->session()->regenerate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                throw new AuthenticationException('Unauthenticated.', [$guard]);
            }

            $loginRoute = $guard === 'campus' ? 'campus.login' : 'login';

            return redirect()
                ->route($loginRoute)
                ->with('error', 'Tu contraseña cambió. Inicia sesión nuevamente con la contraseña vigente.');
        }

        if ($storedHash === null) {
            $request->session()->put($sessionKey, $passwordHash);
        }

        return tap($next($request), function () use ($request, $auth, $sessionKey): void {
            if ($auth->check()) {
                $request->session()->put($sessionKey, $auth->user()->getAuthPassword());
            }
        });
    }
}
