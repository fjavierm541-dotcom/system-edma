<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    // Laravel no conserva automáticamente la cookie entre peticiones de una prueba.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $sesion = session()->driver();
        $nombre = $sesion->getName();
        $cookies[$nombre] ??= encrypt(
            \Illuminate\Cookie\CookieValuePrefix::create($nombre, app('encrypter')->getKey()).$sesion->getId(),
            false
        );

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    // actingAs simula un ingreso explícito. Nunca emitir evidencias desde el middleware.
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        $guard ??= 'web';
        if ($user instanceof \App\Models\User && in_array($guard, ['web', 'campus'], true)) {
            $this->assertSame('system_edma_testing', \Illuminate\Support\Facades\DB::connection()->getDatabaseName());
            $this->assertGreaterThan(0, \Illuminate\Support\Facades\DB::transactionLevel());
            $validado = $user->fresh();
            if ($validado->activo && \App\Services\Seguridad\PermisosSesion::vigentes($validado, $guard, false)) {
                app(\App\Services\Seguridad\SesionInstitucional::class)->emitir($guard, $validado);
            }
        }

        return parent::actingAs($user, $guard);
    }
}
