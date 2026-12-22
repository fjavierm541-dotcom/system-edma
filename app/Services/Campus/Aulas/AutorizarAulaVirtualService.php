<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\GrupoDocente;
use App\Models\Matricula;
use App\Models\User;

class AutorizarAulaVirtualService
{
    public function __construct(
        private readonly ResolverActorCampusService $resolver
    ) {}

    public function puedeVer(User $user, AulaVirtual $aula): bool
    {
        if ($this->puedeVerComoDocente($user, $aula)) {
            return true;
        }

        return $this->estadoVisibleParaEstudiante($aula)
            && $this->tieneMatriculaAutorizada($user, $aula);
    }

    public function tieneMatriculaAutorizada(User $user, AulaVirtual $aula): bool
    {
        $estudiante = $this->resolver->estudiante($user);
        if (! $estudiante || ! $aula->grupo()->exists()) {
            return false;
        }

        return Matricula::query()
            ->where('estudiante_id', $estudiante->id)
            ->where('grupo_id', $aula->grupo_id)
            ->whereIn('estado', ['activa', 'finalizada'])
            ->exists();
    }

    public function puedeVerComoDocente(User $user, AulaVirtual $aula): bool
    {
        $docente = $this->resolver->docente($user);

        if (! $docente) {
            return false;
        }

        $asignacionActual = GrupoDocente::query()
            ->where('grupo_id', $aula->grupo_id)
            ->where('docente_id', $docente->id)
            ->where('activo', true)
            ->whereHas('grupo')
            ->exists();

        if ($asignacionActual) {
            return true;
        }

        return $aula->estado === 'archivada'
            && GrupoDocente::query()
                ->where('grupo_id', $aula->grupo_id)
                ->where('docente_id', $docente->id)
                ->where('activo', false)
                ->exists();
    }

    public function puedeGestionar(User $user, AulaVirtual $aula): bool
    {
        $docente = $this->resolver->docente($user);

        if (! $docente || ! in_array($aula->estado, ['preparacion', 'activa', 'cerrada'], true)) {
            return false;
        }

        return GrupoDocente::query()
            ->where('grupo_id', $aula->grupo_id)
            ->where('docente_id', $docente->id)
            ->where('activo', true)
            ->whereHas('grupo')
            ->exists();
    }

    public function puedeGestionarSecciones(User $user, AulaVirtual $aula): bool
    {
        return in_array($aula->estado, ['preparacion', 'activa'], true)
            && $this->puedeGestionar($user, $aula);
    }

    private function estadoVisibleParaEstudiante(AulaVirtual $aula): bool
    {
        if ($aula->estado === 'activa') {
            return true;
        }

        return $aula->estado === 'cerrada'
            && $aula->acceso_estudiantes_hasta
            && now()->lte($aula->acceso_estudiantes_hasta);
    }
}
