<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\GrupoDocente;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListarAulasAutorizadasService
{
    public function __construct(
        private readonly ResolverActorCampusService $resolver,
        private readonly SincronizarAulasVirtualesService $sincronizar
    ) {}

    public function estadosPermitidos(User $user): array
    {
        if ($this->resolver->docente($user)) {
            return ['preparacion' => 'Preparación', 'activa' => 'Activa', 'cerrada' => 'Cerrada', 'archivada' => 'Archivada'];
        }

        return $this->resolver->estudiante($user) ? ['activa' => 'Activa', 'cerrada' => 'Cerrada'] : [];
    }

    public function ejecutar(User $user, ?string $buscar, ?string $estado): LengthAwarePaginator
    {
        $gruposDocente = [];
        $gruposDocenteHistoricos = [];
        $gruposEstudiante = [];

        if ($docente = $this->resolver->docente($user)) {
            $gruposDocente = GrupoDocente::query()
                ->where('docente_id', $docente->id)
                ->where('activo', true)
                ->whereHas('grupo')
                ->pluck('grupo_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $gruposDocenteHistoricos = GrupoDocente::query()
                ->where('docente_id', $docente->id)
                ->where('activo', false)
                ->pluck('grupo_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        if ($estudiante = $this->resolver->estudiante($user)) {
            $gruposEstudiante = Matricula::query()
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('estado', ['activa', 'finalizada'])
                ->whereHas('grupo')
                ->pluck('grupo_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $gruposVigentes = array_values(array_unique(array_merge($gruposDocente, $gruposEstudiante)));

        if ($gruposVigentes !== []) {
            $this->sincronizar->ejecutar($gruposVigentes);
        }

        $tieneAccesos = $gruposDocente !== []
            || $gruposDocenteHistoricos !== []
            || $gruposEstudiante !== [];

        $consulta = AulaVirtual::query();

        if (! $tieneAccesos) {
            $consulta->whereRaw('1 = 0');
        } else {
            $consulta->where(function (Builder $query) use (
                $gruposDocente,
                $gruposDocenteHistoricos,
                $gruposEstudiante
            ): void {
                if ($gruposDocente !== []) {
                    $query->orWhereIn('grupo_id', $gruposDocente);
                }

                if ($gruposEstudiante !== []) {
                    $query->orWhere(function (Builder $estudianteQuery) use ($gruposEstudiante): void {
                        $estudianteQuery
                            ->whereIn('grupo_id', $gruposEstudiante)
                            ->where(function (Builder $estadoQuery): void {
                                $estadoQuery
                                    ->where('estado', 'activa')
                                    ->orWhere(function (Builder $cerradaQuery): void {
                                        $cerradaQuery
                                            ->where('estado', 'cerrada')
                                            ->where('acceso_estudiantes_hasta', '>=', now());
                                    });
                            });
                    });
                }

                if ($gruposDocenteHistoricos !== []) {
                    $query->orWhere(function (Builder $historicaQuery) use ($gruposDocenteHistoricos): void {
                        $historicaQuery
                            ->whereIn('grupo_id', $gruposDocenteHistoricos)
                            ->where('estado', 'archivada');
                    });
                }
            });
        }

        $consulta->with([
            'portadaArchivo',
            'grupoHistorico.nivelHistorico.programaHistorico',
            'grupoHistorico.periodoAcademicoHistorico',
            'grupoHistorico.docentes.docente.empleado.persona',
        ]);

        if (filled($buscar)) {
            $termino = trim($buscar);

            $consulta->whereHas('grupoHistorico', function (Builder $grupoQuery) use ($termino): void {
                $grupoQuery
                    ->where('nombre', 'like', "%{$termino}%")
                    ->orWhere('codigo', 'like', "%{$termino}%")
                    ->orWhereHas('nivelHistorico', function (Builder $nivelQuery) use ($termino): void {
                        $nivelQuery
                            ->where('nombre', 'like', "%{$termino}%")
                            ->orWhereHas('programaHistorico', fn (Builder $programaQuery) => $programaQuery
                                ->where('nombre', 'like', "%{$termino}%"));
                    })
                    ->orWhereHas('periodoAcademicoHistorico', fn (Builder $periodoQuery) => $periodoQuery
                        ->where('nombre', 'like', "%{$termino}%"));
            });
        }

        if (filled($estado)) {
            $consulta->where('estado', $estado);
        }

        return $consulta
            ->orderByRaw("FIELD(estado, 'activa', 'preparacion', 'cerrada', 'archivada')")
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();
    }
}
