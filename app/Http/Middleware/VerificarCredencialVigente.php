<?php

namespace App\Http\Middleware;

use App\Services\Seguridad\SesionInstitucional;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VerificarCredencialVigente
{
    public function __construct(private SesionInstitucional $sesiones)
    {
    }

    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $escritura = ! $request->isMethodSafe();
        $operacion = function () use ($request, $next, $guard, $escritura) {
            if ($this->sesiones->verificar($guard, $escritura)) {
                $id = $request->session()->getId();
                $response = $next($request);
                if ($id === $request->session()->getId()
                    && ($response->isSuccessful() || $response->isRedirect())
                    && ! $request->session()->has('errors')
                    && $this->actividadInteractiva($request, $response)) {
                    $this->sesiones->registrarActividad($guard);
                }

                return $response;
            }

            $this->sesiones->salir($guard);
            $mensaje = 'Su sesión ya no está vigente. Inicie sesión nuevamente.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 401)
                : redirect()->route($guard === 'campus' ? 'campus.login' : 'login')->with('error', $mensaje);
        };

        // La decisión y las escrituras protegidas comparten los bloqueos de InnoDB.
        return $escritura ? DB::transaction($operacion) : $operacion();
    }

    private function actividadInteractiva(Request $request, Response $response): bool
    {
        if ($request->isMethod('HEAD') || $request->hasHeader('Purpose') || $request->hasHeader('Sec-Purpose')
            || $request->header('Sec-Fetch-Site') === 'cross-site') {
            return false;
        }

        // El guard, la autorización y CSRF se validan antes de clasificar actividad.
        if (! $request->isMethodSafe() && $request->routeIs(
            'campus.aulas.evaluaciones.respuestas.guardar', 'campus.aulas.calificaciones.lote',
            'campus.aulas.evaluaciones.preguntas.store'
        )) {
            return $response->isSuccessful();
        }

        if ($request->ajax() || $request->expectsJson() || $request->isJson()
            || $request->header('Sec-Fetch-Mode', 'navigate') !== 'navigate'
            || $request->header('Sec-Fetch-Dest', 'document') !== 'document'
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            || $response->headers->has('Content-Disposition')
            || $request->routeIs('campus.aulas.contenidos.importar.resumen', 'campus.aulas.evaluaciones.finalizar')) {
            return false;
        }

        if ($request->hasHeader('Sec-Fetch-User')) {
            return $request->header('Sec-Fetch-User') === '?1';
        }

        // Los navegadores antiguos y algunos proxies omiten Fetch Metadata.
        // Limitar la alternativa a documentos HTML y formularios del propio sitio.
        if (! in_array('text/html', $request->getAcceptableContentTypes(), true)) {
            return false;
        }

        if (! $request->isMethodSafe()) {
            $token = $request->request->get('_token');

            return is_string($token) && hash_equals($request->session()->token(), $token);
        }

        return $request->isMethod('GET')
            && ($response->isSuccessful() || $request->routeIs('portal.inicio'));
    }
}
