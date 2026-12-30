<?php

namespace App\Services\Campus\Estudiantes;

use App\Models\AulaVirtual;
use App\Models\AulaAnuncio;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Calendario\ObtenerCalendarioCampusService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use App\Services\Campus\Asignaciones\ObtenerAsignacionesCampusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ObtenerDashboardEstudianteService
{
    public function __construct(
        private readonly ResolverActorCampusService $resolver,
        private readonly SincronizarAulasVirtualesService $sincronizar,
        private readonly ObtenerAsignacionesCampusService $asignaciones,
        private readonly ObtenerCalendarioCampusService $calendario
    ) {}

    /** @return array{aulas: Collection, proximasAsignaciones: Collection, anunciosRecientes: Collection} */
    public function ejecutar(User $user): array
    {
        $estudiante = $this->resolver->estudiante($user);

        if (! $estudiante) {
            return $this->vacio();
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
            return $this->vacio();
        }

        $this->sincronizar->ejecutar($gruposAutorizados->all());

        $aulas = AulaVirtual::query()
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
                'portadaArchivo',
                'grupoHistorico.periodoAcademicoHistorico',
                'grupoHistorico.docentes.docente.empleado.persona',
            ])
            ->orderByRaw("FIELD(estado, 'activa', 'cerrada')")
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        $contextoAsignaciones = $this->asignaciones->ejecutar($user);
        $todasAsignaciones = $contextoAsignaciones['asignaciones'];
        $proximasAsignaciones = $this->calendario->proximos(
            $this->calendario->eventos($todasAsignaciones)
        )->take(4)->values();
        $anunciosRecientes = AulaAnuncio::query()
            ->whereIn('aula_virtual_id', $contextoAsignaciones['aulas']->pluck('id'))
            ->where('estado', 'publicado')
            ->where(fn ($query) => $query->whereNull('publicar_at')->orWhere('publicar_at', '<=', now()))
            ->with('aulaVirtual.grupoHistorico')
            ->orderByDesc('fijado')->orderByDesc('publicado_at')->limit(3)->get();

        return compact('aulas', 'proximasAsignaciones', 'anunciosRecientes');
    }

    private function vacio(): array
    {
        return ['aulas' => collect(), 'proximasAsignaciones' => collect(), 'anunciosRecientes' => collect()];
    }
}
