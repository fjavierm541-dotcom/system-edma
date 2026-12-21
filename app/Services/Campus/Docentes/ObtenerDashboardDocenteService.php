<?php

namespace App\Services\Campus\Docentes;

use App\Models\AulaVirtual;
use App\Models\GrupoDocente;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use Illuminate\Support\Collection;

class ObtenerDashboardDocenteService
{
    public function __construct(
        private readonly ResolverActorCampusService $resolver,
        private readonly SincronizarAulasVirtualesService $sincronizar
    ) {}

    /** @return array{cantidadAulasActivas: int, cantidadEstudiantesActivos: int, aulas: Collection<int, AulaVirtual>} */
    public function ejecutar(User $user): array
    {
        $docente = $this->resolver->docente($user);

        if (! $docente) {
            return [
                'cantidadAulasActivas' => 0,
                'cantidadEstudiantesActivos' => 0,
                'aulas' => collect(),
            ];
        }

        $gruposAutorizados = GrupoDocente::query()
            ->where('docente_id', $docente->id)
            ->where('activo', true)
            ->whereHas('grupo')
            ->pluck('grupo_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($gruposAutorizados->isEmpty()) {
            return [
                'cantidadAulasActivas' => 0,
                'cantidadEstudiantesActivos' => 0,
                'aulas' => collect(),
            ];
        }

        $this->sincronizar->ejecutar($gruposAutorizados->all());

        $consultaAulas = AulaVirtual::query()->whereIn('grupo_id', $gruposAutorizados);
        $gruposConAulaActiva = (clone $consultaAulas)
            ->where('estado', 'activa')
            ->pluck('grupo_id');

        $cantidadEstudiantesActivos = $gruposConAulaActiva->isEmpty()
            ? 0
            : Matricula::query()
                ->whereIn('grupo_id', $gruposConAulaActiva)
                ->where('estado', 'activa')
                ->distinct()
                ->count('estudiante_id');

        return [
            'cantidadAulasActivas' => $gruposConAulaActiva->count(),
            'cantidadEstudiantesActivos' => $cantidadEstudiantesActivos,
            'aulas' => (clone $consultaAulas)
                ->with([
                    'grupoHistorico.nivelHistorico.programaHistorico',
                    'grupoHistorico.periodoAcademicoHistorico',
                    'grupoHistorico.docentes.docente.empleado.persona',
                ])
                ->orderByRaw("FIELD(estado, 'activa', 'preparacion', 'cerrada', 'archivada')")
                ->orderByDesc('id')
                ->limit(4)
                ->get(),
        ];
    }
}
