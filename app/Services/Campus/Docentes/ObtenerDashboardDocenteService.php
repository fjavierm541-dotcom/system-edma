<?php

namespace App\Services\Campus\Docentes;

use App\Models\AulaVirtual;
use App\Models\AulaAnuncio;
use App\Models\AulaTareaEntregaVersion;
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

    /** @return array{cantidadAulasActivas: int, cantidadEstudiantesActivos: int, aulas: Collection, entregasPendientes: Collection, anunciosRecientes: Collection} */
    public function ejecutar(User $user): array
    {
        $docente = $this->resolver->docente($user);

        if (! $docente) {
            return [
                'cantidadAulasActivas' => 0,
                'cantidadEstudiantesActivos' => 0,
                'aulas' => collect(),
                'entregasPendientes' => collect(),
                'anunciosRecientes' => collect(),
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
                'entregasPendientes' => collect(),
                'anunciosRecientes' => collect(),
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

        $aulaIds = (clone $consultaAulas)->pluck('id');
        $entregasPendientes = AulaTareaEntregaVersion::query()
            ->where('estado', 'enviada')
            ->whereNull('calificada_at')
            ->whereNull('devuelta_at')
            ->whereHas('entrega.tarea.actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $aulaIds))
            ->with(['entrega.matricula.estudiante.persona', 'entrega.tarea.actividad.contenido.seccion.aulaVirtual.grupoHistorico'])
            ->orderBy('enviada_at')->limit(4)->get();
        $anunciosRecientes = AulaAnuncio::query()
            ->whereIn('aula_virtual_id', $aulaIds)
            ->where('estado', 'publicado')
            ->where(fn ($query) => $query->whereNull('publicar_at')->orWhere('publicar_at', '<=', now()))
            ->with('aulaVirtual.grupoHistorico')
            ->orderByDesc('fijado')->orderByDesc('publicado_at')->limit(3)->get();

        return [
            'cantidadAulasActivas' => $gruposConAulaActiva->count(),
            'cantidadEstudiantesActivos' => $cantidadEstudiantesActivos,
            'aulas' => (clone $consultaAulas)
                ->with([
                    'grupoHistorico.nivelHistorico.programaHistorico',
                    'portadaArchivo',
                    'grupoHistorico.periodoAcademicoHistorico',
                    'grupoHistorico.docentes.docente.empleado.persona',
                ])
                ->orderByRaw("FIELD(estado, 'activa', 'preparacion', 'cerrada', 'archivada')")
                ->orderByDesc('id')
                ->limit(4)
                ->get(),
            'entregasPendientes' => $entregasPendientes,
            'anunciosRecientes' => $anunciosRecientes,
        ];
    }
}
