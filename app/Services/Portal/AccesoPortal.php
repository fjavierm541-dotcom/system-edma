<?php

namespace App\Services\Portal;

use App\Models\User;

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
                if ($usuario->tieneRolActivo($rol)) {
                    return $destino;
                }
            }
        }

        return null;
    }
}
