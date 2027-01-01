<?php

namespace App\Services\Seguridad;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PermisosSesion
{
    private const ROLES = [
        'web' => ['Administrador', 'Estudiante', 'Docente'],
        'campus' => ['Docente', 'Estudiante'],
    ];

    // La pareja puede volver a existir. El id de asignación y la versión deben coincidir.
    public static function vigentes(User $usuario, string $guard, bool $bloquear): array
    {
        $consulta = DB::table('role_user as ru')->useWritePdo()
            ->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('ru.user_id', $usuario->id)->where('r.activo', true)
            ->whereIn('r.nombre', self::ROLES[$guard])->orderBy('r.id');
        if ($bloquear) {
            $consulta->sharedLock();
        }

        $roles = [];
        foreach ($consulta->get(['r.nombre', 'r.id', 'r.version_autorizacion', 'ru.id as asignacion']) as $rol) {
            $roles[$rol->nombre] = [$rol->id, $rol->asignacion, $rol->version_autorizacion];
        }

        return array_intersect_key($roles, array_flip(self::ROLES[$guard]));
    }

    public static function establecer(User $usuario, string $guard, array $roles): void
    {
        request()->attributes->set("edma.roles.$guard", [$usuario->id, $roles]);
    }

    public static function nombres(?User $usuario, string $guard = 'web'): array
    {
        [$id, $roles] = request()->attributes->get("edma.roles.$guard", [null, []]);

        return $usuario && $usuario->activo && $usuario->id === $id ? array_keys($roles) : [];
    }

    public static function permite(?User $usuario, string $rol, string $guard = 'web'): bool
    {
        return in_array($rol, self::nombres($usuario, $guard), true);
    }
}
