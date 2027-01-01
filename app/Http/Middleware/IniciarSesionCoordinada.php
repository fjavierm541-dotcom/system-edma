<?php

namespace App\Http\Middleware;

use App\Services\Seguridad\SesionInstitucional;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Contracts\Cache\Factory as CacheFactory;

final class IniciarSesionCoordinada extends StartSession
{
    public function __construct(SessionManager $manager, CacheFactory $cache)
    {
        parent::__construct($manager, fn () => $cache);
    }

    public function handle($request, Closure $next)
    {
        try {
            if ($request->routeIs('login*', 'password.change.*', 'campus.login*', 'campus.password.*')
                && array_intersect(['password', 'current_password', 'password_confirmation'], $request->query->keys())) {
                return response('Utilice el formulario para enviar sus credenciales.', 400);
            }

            $response = parent::handle($request, $next);
            if ($request->routeIs('login*', 'password.change.*', 'campus.login*', 'campus.password.*',
                'portal.usuarios.*', 'portal.solicitudes-inscripcion.show')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        } catch (LockTimeoutException) {
            return response('La sesión está ocupada. Recargue la página.', 409);
        }
    }

    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        $original = $session->getId();

        return parent::handleStatefulRequest($request, $session, function ($request) use ($next, $session, $original) {
            $response = $next($request);
            $guard = $request->attributes->get('edma.verificada');
            if ($original === $session->getId() && $guard) {
                $request->attributes->set('edma.sin_cookie', true);
                if (! app(SesionInstitucional::class)->vinculada($guard)) {
                    $request->attributes->set('edma.obsoleta', true);

                    return response('Su sesión cambió. Recargue la página.', 409);
                }
            }

            return $response;
        });
    }

    protected function saveSession($request)
    {
        if (! $request->attributes->get('edma.obsoleta')) {
            parent::saveSession($request);
        }
    }

    protected function addCookieToResponse($response, $session)
    {
        if (request()->attributes->get('edma.obsoleta') || request()->attributes->get('edma.sin_cookie')) {
            $response->headers->removeCookie('XSRF-TOKEN', config('session.path'), config('session.domain'));

            return;
        }

        parent::addCookieToResponse($response, $session);
    }
}
