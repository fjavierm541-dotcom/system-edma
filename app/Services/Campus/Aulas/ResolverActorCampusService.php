<?php

namespace App\Services\Campus\Aulas;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\User;

class ResolverActorCampusService
{
    public function docente(User $user): ?Docente
    {
        if (! \App\Services\Seguridad\PermisosSesion::permite($user, 'Docente', 'campus') || ! $user->persona_id) {
            return null;
        }

        return Docente::query()
            ->where('estado', 'activo')
            ->whereHas('empleado', function ($query) use ($user): void {
                $query
                    ->where('persona_id', $user->persona_id)
                    ->where('estado', 'activo');
            })
            ->first();
    }

    public function estudiante(User $user): ?Estudiante
    {
        if (! \App\Services\Seguridad\PermisosSesion::permite($user, 'Estudiante', 'campus') || ! $user->persona_id) {
            return null;
        }

        return Estudiante::query()
            ->where('persona_id', $user->persona_id)
            ->where('estado', 'activo')
            ->first();
    }
}
