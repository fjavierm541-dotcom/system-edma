<?php

namespace App\Services\Campus\Aulas;

use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\User;

class ResolverActorCampusService
{
    public function docente(User $user): ?Docente
    {
        if (! $user->tieneRolActivo('Docente') || ! $user->persona_id) {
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
        if (! $user->tieneRolActivo('Estudiante') || ! $user->persona_id) {
            return null;
        }

        return Estudiante::query()
            ->where('persona_id', $user->persona_id)
            ->where('estado', 'activo')
            ->first();
    }
}
