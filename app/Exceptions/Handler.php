<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    private function procesaCredenciales(Request $request): bool
    {
        return $request->routeIs('login.store', 'campus.login.store', 'password.change.update',
            'campus.password.update', 'portal.usuarios.store', 'portal.usuarios.restablecer-password',
            'portal.solicitudes-inscripcion.aprobar');
    }

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            if (app()->bound('request') && $this->procesaCredenciales(request())) {
                logger()->error('Error al procesar credenciales.', ['tipo' => $e::class]);

                return false;
            }
        });

        $this->renderable(function (Throwable $e, Request $request) {
            if (! $this->procesaCredenciales($request)
                || $e instanceof \Illuminate\Validation\ValidationException
                || $e instanceof \Illuminate\Auth\AuthenticationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500)) {
                return null;
            }

            $mensaje = 'No se pudo completar la operación. Vuelva a iniciar sesión antes de intentarlo.';
            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 500)
                : response($mensaje, 500);
        });

        $this->renderable(function (HttpExceptionInterface $exception, Request $request) {
            $status = $exception->getStatusCode();

            if ($status === 419 && $request->routeIs('portal.*', 'campus.*', 'login.store', 'logout', 'password.change.*')) {
                $mensaje = 'Su sesión cambió. Recargue la página y vuelva a intentarlo.';

                return $request->expectsJson()
                    ? response()->json(['message' => $mensaje], 419)
                    : response($mensaje, 419);
            }

            if ($status === 403 && $request->routeIs('portal.*', 'password.change.*', 'logout')) {
                $mensaje = 'No tiene permiso para acceder a esta sección o realizar esta operación.';
                if (str_starts_with($exception->getMessage(), 'No se encontró un expediente')) {
                    $mensaje = 'No se encontró el expediente asociado a su cuenta. Comuníquese con Administración.';
                }

                return $request->expectsJson()
                    ? response()->json(['message' => $mensaje], 403)
                    : response()->view('errors.portal', compact('mensaje'), 403);
            }

            if (
                in_array($status, [403, 404], true)
                && ($request->is('campus-edma') || $request->is('campus-edma/*'))
            ) {
                return response()->view('errors.campus', ['status' => $status], $status);
            }

            return null;
        });
    }
}
