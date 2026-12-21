<?php

namespace App\Services\Campus\Estudiantes;

use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ObtenerDashboardEstudianteService
{
    public function __construct(
        private readonly ResolverActorCampusService $resolver,
        private readonly SincronizarAulasVirtualesService $sincronizar
    ) {}

    /** @return Collection<int, AulaVirtual> */
    public function ejecutar(User $user): Collection
    {
        $estudiante = $this->resolver->estudiante($user);

        if (! $estudiante) {
            return collect();
        }

        $gruposAutorizados = Matricula::query()
            ->where('estudiante_id', $estudiante->id)
            ->whereIn('estado', ['activa', 'finalizada'])
            ->whereHas('grupo')
            ->pluck('grupo_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($gruposAutorizados->isEmpty()) {
            return collect();
        }

        $this->sincronizar->ejecutar($gruposAutorizados->all());

        return AulaVirtual::query()
            ->whereIn('grupo_id', $gruposAutorizados)
            ->where(function (Builder $query): void {
                $query
                    ->where('estado', 'activa')
                    ->orWhere(function (Builder $cerrada): void {
                        $cerrada
                            ->where('estado', 'cerrada')
                            ->where('acceso_estudiantes_hasta', '>=', now());
                    });
            })
            ->with([
                'grupoHistorico.nivelHistorico.programaHistorico',
                'grupoHistorico.periodoAcademicoHistorico',
                'grupoHistorico.docentes.docente.empleado.persona',
            ])
            ->orderByRaw("FIELD(estado, 'activa', 'cerrada')")
            ->orderByDesc('id')
            ->limit(4)
            ->get();
    }
}
