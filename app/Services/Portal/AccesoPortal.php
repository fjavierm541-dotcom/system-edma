<?php

namespace App\Services\Portal;

use App\Models\User;
use App\Services\Seguridad\PermisosSesion;
use Illuminate\Http\Request;

final class AccesoPortal
{
    private const INICIOS = [
        'Administrador' => 'portal.admin.inicio',
        'Estudiante' => 'portal.estudiante.inicio',
        'Docente' => 'portal.docente.inicio',
    ];

    public static function inicio(User $usuario): ?string
    {
        if ($usuario->activo) {
            foreach (self::INICIOS as $rol => $destino) {
                if (PermisosSesion::permite($usuario, $rol)) {
                    return $destino;
                }
            }
        }

        return null;
    }

    /** Una resolución por página. Las relaciones solo determinan si existe expediente. */
    public static function navegacion(Request $request): array
    {
        $usuario = $request->user('web');
        $roles = PermisosSesion::nombres($usuario);
        $inicio = $request->attributes->get('portal.inicio');
        $persona = $usuario->persona;
        $perfiles = [];
        if ($persona && in_array('Administrador', $roles, true)) {
            $perfiles['Administrador'] = route('portal.personas.show', $persona);
        }
        if (in_array('Estudiante', $roles, true) && $persona?->estudiante) {
            $perfiles['Estudiante'] = route('portal.mi-perfil.index');
        }
        if (in_array('Docente', $roles, true) && $persona?->empleado?->docente) {
            $perfiles['Docente'] = route('portal.docente.mi-perfil.index');
        }

        $area = $roles[0];
        foreach ($roles as $rol) {
            if (in_array('rol:'.$rol, $request->route()->middleware(), true)) {
                $area = $rol;
                break;
            }
        }
        $perfil = $perfiles[$area] ?? (reset($perfiles) ?: null);

        return compact('roles', 'inicio', 'area', 'perfiles', 'perfil');
    }
}
