<?php

namespace App\Services\Seguridad;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class SesionInstitucional
{
    private const GUARDS = ['web', 'campus'];

    private function huella(string $guard, array $datos, string $sid): string
    {
        // Clave de propósito exclusivo derivada de la clave institucional existente.
        $clave = hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'edma/vinculos/v1/'.$guard);

        return hash_hmac('sha256', serialize([$guard, $datos, $sid]), $clave, true);
    }

    private function vinculo(string $guard, array $datos, string $sid)
    {
        $ahora = $this->ahora();

        return DB::table('vinculos_sesion')->useWritePdo()
            ->where('huella_sesion', $this->huella($guard, $datos, $sid))
            ->where('expira_en', '>', $ahora)
            ->when(($datos['limite'] ?? '') <= $ahora, fn ($query) => $query->whereRaw('1 = 0'));
    }

    private function ahora(): string
    {
        return Date::now()->format('Y-m-d H:i:s.u');
    }

    public function ingresar(string $guard, array $credenciales): void
    {
        $auth = Auth::guard($guard);
        if (! $auth->validate($credenciales)) {
            $this->rechazar();
        }

        $this->emitir($guard, $auth->getLastAttempted());
    }

    private function rechazar(): never
    {
        throw ValidationException::withMessages(['username' => 'El código EDMA o la contraseña son incorrectos.']);
    }

    /** Solo después de validar explícitamente las credenciales. */
    public function emitir(string $guard, User $validado): void
    {
        DB::transaction(function () use ($guard, $validado) {
            $usuario = User::query()->lockForUpdate()->find($validado->id);
            if (! $usuario?->activo || ! hash_equals($usuario->getAuthPassword(), $validado->getAuthPassword())
                || $validado->version_sesion !== $usuario->version_sesion) {
                $this->rechazar();
            }

            $roles = PermisosSesion::vigentes($usuario, $guard, true);
            if (! $roles) {
                $this->rechazar();
            }

            $datos = ['usuario' => $usuario->id, 'version' => $usuario->version_sesion, 'roles' => $roles];
            $datos['limite'] = Date::now()->addMinutes(config('session.lifetime'))->format('Y-m-d H:i:s.u');
            $this->rotar($guard, $usuario, $datos, true);
            $usuario->update(['ultimo_acceso_at' => now()]);
        });
    }

    private function vencimiento(array $datos): string
    {
        $inactividad = Date::now()->addMinutes(config('session.inactividad'))->format('Y-m-d H:i:s.u');

        return min($datos['limite'], $inactividad);
    }

    public function registrarActividad(string $guard): void
    {
        $datos = session("edma.$guard");
        $vence = $this->vencimiento($datos);

        // Una respuesta atrasada no puede insertar, acortar ni recuperar un vínculo.
        $this->vinculo($guard, $datos, session()->getId())
            ->where('expira_en', '<', $vence)
            ->update(['expira_en' => $vence]);
    }

    public function vinculada(string $guard): bool
    {
        $datos = session("edma.$guard");

        return is_array($datos) && $this->vinculo($guard, $datos, session()->getId())->exists();
    }

    public function verificar(string $guard, bool $escritura): bool
    {
        $auth = Auth::guard($guard);
        $datos = session("edma.$guard");
        $marca = session("password_hash_$guard");
        if (! is_array($datos) || ! is_string($marca) || ! is_array($datos['roles'] ?? null)
            || ($datos['usuario'] ?? null) !== $auth->id() || $auth->viaRemember()) {
            return false;
        }

        $consulta = User::query()->useWritePdo();
        $usuario = ($escritura ? $consulta->lockForUpdate() : $consulta)->find($auth->id());
        if (! $usuario?->activo || ($datos['version'] ?? null) !== $usuario->version_sesion
            || ! hash_equals($usuario->getAuthPassword(), $marca)) {
            return false;
        }

        $vigentes = PermisosSesion::vigentes($usuario, $guard, $escritura);
        $roles = array_filter($vigentes, fn ($tupla, $nombre) => ($datos['roles'][$nombre] ?? null) === $tupla, ARRAY_FILTER_USE_BOTH);
        $vinculo = $this->vinculo($guard, $datos, session()->getId());
        if (! $roles || ! ($escritura ? $vinculo->lockForUpdate() : $vinculo)->first(['id'])) {
            return false;
        }

        request()->attributes->set('edma.verificada', $guard);
        $auth->setUser($usuario);
        PermisosSesion::establecer($usuario, $guard, $roles);

        return true;
    }

    public function cambiarClave(string $guard, string $nueva, ?string $actual): void
    {
        DB::transaction(function () use ($guard, $nueva, $actual) {
            abort_unless($this->verificar($guard, true), 401);
            $usuario = Auth::guard($guard)->user();
            if (! $usuario->debe_cambiar_password && ($actual === null || ! Hash::check($actual, $usuario->getAuthPassword()))) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.']);
            }
            if (Hash::check($nueva, $usuario->getAuthPassword())) {
                throw ValidationException::withMessages(['password' => 'La nueva contraseña debe ser diferente de la actual.']);
            }

            abort_unless($usuario->update(['password' => Hash::make($nueva), 'debe_cambiar_password' => false]), 500);
            $datos = session("edma.$guard");
            $datos['version'] = $usuario->version_sesion;
            $this->rotar($guard, $usuario, $datos, false);
        });
    }

    public function salir(string $guard): void
    {
        DB::transaction(fn () => $this->rotar($guard, null, null, false));
    }

    private function rotar(string $guard, ?User $usuario, ?array $datos, bool $ingreso): void
    {
        $sesion = session()->driver();
        $anterior = $sesion->getId();
        $auth = Auth::guard($guard);
        if ($ingreso) {
            // SessionGuard::login ya destruye el identificador anterior.
            $auth->login($usuario);
            $sesion->regenerateToken();
        } else {
            if (! $usuario) {
                $auth->logoutCurrentDevice();
                $sesion->forget($guard === 'web' ? 'url.intended' : 'campus.url.intended');
                request()->attributes->remove("edma.roles.$guard");
            }
            $sesion->regenerate(true);
        }

        $vinculosActualizados = 0;
        foreach (self::GUARDS as $actual) {
            $previos = $sesion->get("edma.$actual");
            if (! is_array($previos)) {
                continue;
            }
            $consulta = $this->vinculo($actual, $previos, $anterior);
            if ($actual === $guard && ($ingreso || ! $usuario)) {
                $vinculosActualizados += $consulta->update(['expira_en' => $this->ahora()]);
                continue;
            }

            // Comparación y sustitución atómicas. Nunca insertar ni prolongar al rotar.
            $nuevos = $actual === $guard ? $datos : $previos;
            $cambios = $consulta->update([
                'huella_sesion' => $this->huella($actual, $nuevos, $sesion->getId()),
            ]);
            $vinculosActualizados += $cambios;
            if ($actual === $guard) {
                abort_unless($cambios === 1, 401);
            }
        }

        if (! $usuario) {
            if (! $vinculosActualizados && $sesion->has("edma.$guard")) {
                // Una respuesta perdedora no puede sustituir la cookie de otra rotación.
                request()->attributes->set('edma.obsoleta', true);
            }
            $sesion->forget(["edma.$guard", "password_hash_$guard"]);

            return;
        }

        if ($ingreso) {
            DB::table('vinculos_sesion')->insert([
                'huella_sesion' => $this->huella($guard, $datos, $sesion->getId()),
                'expira_en' => $this->vencimiento($datos),
            ]);
        }

        $sesion->put("edma.$guard", $datos);
        $sesion->put("password_hash_$guard", $usuario->getAuthPassword());
    }
}
