<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\GrupoDocente;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ObtenerAulasAutorizadasCampusService
{
    public function __construct(private readonly ResolverActorCampusService $resolver) {}

    /** @return Collection<int, AulaVirtual> */
    public function ejecutar(User $user): Collection
    {
        $gruposDocente = collect();
        $gruposHistoricos = collect();
        $gruposEstudiante = collect();

        if ($docente = $this->resolver->docente($user)) {
            $gruposDocente = GrupoDocente::query()
                ->where('docente_id', $docente->id)
                ->where('activo', true)
                ->whereHas('grupo')
                ->pluck('grupo_id');
            $gruposHistoricos = GrupoDocente::query()
                ->where('docente_id', $docente->id)
                ->where('activo', false)
                ->pluck('grupo_id');
        }

        if ($estudiante = $this->resolver->estudiante($user)) {
            $gruposEstudiante = Matricula::query()
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('estado', ['activa', 'finalizada'])
                ->whereHas('grupo')
                ->pluck('grupo_id');
        }

        if ($gruposDocente->isEmpty() && $gruposHistoricos->isEmpty() && $gruposEstudiante->isEmpty()) {
            return collect();
        }

        return AulaVirtual::query()
            ->where(function (Builder $query) use ($gruposDocente, $gruposHistoricos, $gruposEstudiante): void {
                if ($gruposDocente->isNotEmpty()) {
                    $query->orWhereIn('grupo_id', $gruposDocente);
                }
                if ($gruposHistoricos->isNotEmpty()) {
                    $query->orWhere(fn (Builder $historica) => $historica
                        ->whereIn('grupo_id', $gruposHistoricos)
                        ->where('estado', 'archivada'));
                }
                if ($gruposEstudiante->isNotEmpty()) {
                    $query->orWhere(fn (Builder $estudiantil) => $estudiantil
                        ->whereIn('grupo_id', $gruposEstudiante)
                        ->where(fn (Builder $estado) => $estado
                            ->where('estado', 'activa')
                            ->orWhere(fn (Builder $cerrada) => $cerrada
                                ->where('estado', 'cerrada')
                                ->where('acceso_estudiantes_hasta', '>=', now()))));
                }
            })
            ->with([
                'grupoHistorico.nivelHistorico.programaHistorico',
                'grupoHistorico.periodoAcademicoHistorico',
            ])
            ->orderBy('id')
            ->get();
    }
}
