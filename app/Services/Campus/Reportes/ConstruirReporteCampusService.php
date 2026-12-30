<?php

namespace App\Services\Campus\Reportes;

use App\Models\AulaAsistencia;
use App\Models\AulaCalificacion;
use App\Models\AulaEvaluacionIntento;
use App\Models\AulaTarea;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use Illuminate\Support\Collection;

class ConstruirReporteCampusService
{
    public function __construct(
        private readonly AutorizarAulaVirtualService $autorizacion,
        private readonly ResolverActorCampusService $resolver
    ) {}

    /** @return array{columnas: array<string,string>, filas: Collection, matriculas: Collection, es_docente: bool} */
    public function ejecutar(AulaVirtual $aula, User $user, string $tipo, ?int $matriculaId = null, array $filtros = []): array
    {
        $esDocente = $this->autorizacion->puedeVerComoDocente($user, $aula);
        $matriculas = $this->matriculasAutorizadas($aula, $user, $esDocente);
        if ($matriculaId !== null && ! $matriculas->contains('id', $matriculaId)) {
            abort(403);
        }
        $ids = $matriculaId ? collect([$matriculaId]) : $matriculas->pluck('id');

        [$columnas, $filas] = match ($tipo) {
            'asistencia' => $this->asistencia($aula, $ids, $filtros),
            'tareas' => $this->tareas($aula, $matriculas->whereIn('id', $ids), $esDocente),
            'evaluaciones' => $this->evaluaciones($aula, $ids, $esDocente),
            default => $this->calificaciones($aula, $ids, $esDocente),
        };

        return [
            'columnas' => $columnas,
            'filas' => $filas,
            'matriculas' => $matriculas,
            'es_docente' => $esDocente,
        ];
    }

    private function calificaciones(AulaVirtual $aula, Collection $matriculaIds, bool $esDocente): array
    {
        $filas = AulaCalificacion::query()
            ->whereIn('matricula_id', $matriculaIds)
            ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->when(! $esDocente, fn ($query) => $query
                ->whereNotNull('publicada_at')
                ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
            ->with([
                'matricula' => fn ($query) => $query->withTrashed()->with('estudiante.persona'),
                'actividad.contenido', 'actividad.bloqueCalificacion',
            ])
            ->orderBy('matricula_id')->orderBy('aula_actividad_id')->get()
            ->map(fn (AulaCalificacion $nota) => [
                'codigo' => $nota->matricula?->estudiante?->codigo_estudiante ?? $nota->matricula?->codigo_matricula,
                'estudiante' => $nota->matricula?->estudiante?->persona?->nombre_completo,
                'bloque' => $nota->actividad?->bloqueCalificacion?->titulo ?: 'Sin bloque',
                'actividad' => $nota->actividad?->contenido?->titulo,
                'categoria' => str($nota->actividad?->categoria)->replace('_', ' ')->title()->toString(),
                'maximo' => $nota->actividad?->puntos_maximos,
                'estado' => str($nota->estado)->replace('_', ' ')->title()->toString(),
                'puntos' => $nota->puntos_obtenidos,
                'publicada' => $nota->publicada_at?->format('d/m/Y H:i') ?: 'No',
            ]);

        return [[
            'codigo' => 'Código', 'estudiante' => 'Estudiante', 'bloque' => 'Bloque', 'actividad' => 'Actividad',
            'categoria' => 'Categoría', 'maximo' => 'Puntos máximos', 'estado' => 'Estado', 'puntos' => 'Puntos obtenidos', 'publicada' => 'Publicada',
        ], $filas];
    }

    private function asistencia(AulaVirtual $aula, Collection $matriculaIds, array $filtros): array
    {
        $filas = AulaAsistencia::query()
            ->whereIn('matricula_id', $matriculaIds)
            ->whereHas('sesionClase', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->whereHas('sesionClase', fn ($q) => $q
                ->when($filtros['desde'] ?? null, fn ($q, $dia) => $q->whereDate('inicio_at', '>=', $dia))
                ->when($filtros['hasta'] ?? null, fn ($q, $dia) => $q->whereDate('inicio_at', '<=', $dia)))
            ->with(['matricula' => fn ($q) => $q->withTrashed()->with('estudiante.persona'), 'sesionClase'])
            ->get()->sortBy(fn ($item) => $item->sesionClase->inicio_at?->timestamp)
            ->map(fn (AulaAsistencia $asistencia) => [
                'id' => $asistencia->matricula_id,
                'codigo' => $asistencia->matricula?->estudiante?->codigo_estudiante ?? $asistencia->matricula?->codigo_matricula,
                'estudiante' => $asistencia->matricula?->estudiante?->persona?->nombre_completo,
                'inicio' => $asistencia->sesionClase?->inicio_at?->format('d/m/Y H:i'),
                'fin' => $asistencia->sesionClase?->fin_at?->format('d/m/Y H:i'),
                'sesion' => str($asistencia->sesionClase?->estado)->title()->toString(),
                'asistencia' => str($asistencia->estado)->replace('_', ' ')->title()->toString(),
                'observaciones' => $asistencia->observaciones,
            ])->values();

        $resumen = $filas->groupBy('id')->map(function ($grupo) {
            $estados = $grupo->where('sesion', 'Registrada')->countBy('asistencia');
            return [
                'presentes' => ($estados['Presente'] ?? 0) + ($estados['Tardanza'] ?? 0),
                'ausencias' => ($estados['Ausente'] ?? 0) + ($estados['Ausente Justificada'] ?? 0),
                'tardanzas' => $estados['Tardanza'] ?? 0,
                'justificadas' => $estados['Ausente Justificada'] ?? 0,
            ];
        });
        $filas = $filas->map(fn ($fila) => $fila + $resumen[$fila['id']]);

        return [[
            'codigo' => 'Código', 'estudiante' => 'Estudiante', 'inicio' => 'Inicio', 'fin' => 'Fin',
            'sesion' => 'Estado de sesión', 'asistencia' => 'Asistencia', 'observaciones' => 'Observaciones',
            'presentes' => 'Asistencias', 'ausencias' => 'Ausencias', 'tardanzas' => 'Tardanzas incluidas', 'justificadas' => 'Justificadas incluidas',
        ], $filas];
    }

    private function tareas(AulaVirtual $aula, Collection $matriculas, bool $esDocente): array
    {
        $tareas = AulaTarea::query()
            ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->when(! $esDocente, fn ($query) => $query
                ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
            ->with(['actividad.contenido', 'entregas' => fn ($query) => $query->whereIn('matricula_id', $matriculas->pluck('id')), 'entregas.versiones'])
            ->orderBy('id')->get();
        $filas = collect();
        foreach ($tareas as $tarea) {
            foreach ($matriculas as $matricula) {
                $entrega = $tarea->entregas->firstWhere('matricula_id', $matricula->id);
                $version = $entrega?->versiones?->sortByDesc('numero_intento')->first();
                $filas->push([
                    'codigo' => $matricula->estudiante?->codigo_estudiante ?? $matricula->codigo_matricula,
                    'estudiante' => $matricula->estudiante?->persona?->nombre_completo,
                    'tarea' => $tarea->actividad?->contenido?->titulo,
                    'limite' => $tarea->fecha_limite?->format('d/m/Y H:i'),
                    'estado' => $version ? str($version->estado)->replace('_', ' ')->title()->toString() : 'Sin entrega',
                    'intento' => $version?->numero_intento,
                    'enviada' => $version?->enviada_at?->format('d/m/Y H:i'),
                    'puntos' => $version?->puntos_obtenidos,
                ]);
            }
        }

        return [[
            'codigo' => 'Código', 'estudiante' => 'Estudiante', 'tarea' => 'Tarea', 'limite' => 'Fecha límite',
            'estado' => 'Estado de entrega', 'intento' => 'Intento', 'enviada' => 'Fecha de envío', 'puntos' => 'Puntos obtenidos',
        ], $filas];
    }

    private function evaluaciones(AulaVirtual $aula, Collection $matriculaIds, bool $esDocente): array
    {
        $intentos = AulaEvaluacionIntento::query()
            ->whereIn('matricula_id', $matriculaIds)
            ->whereHas('evaluacion.actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->when(! $esDocente, fn ($query) => $query
                ->whereHas('evaluacion.actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                ->whereHas('evaluacion.actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
            ->with([
                'matricula' => fn ($query) => $query->withTrashed()->with('estudiante.persona'),
                'evaluacion.actividad.contenido', 'preguntas',
            ])
            ->orderBy('matricula_id')->orderBy('aula_evaluacion_id')->orderBy('numero_intento')->get();
        if (! $esDocente) {
            $intentos = $intentos->filter(function (AulaEvaluacionIntento $intento): bool {
                $evaluacion = $intento->evaluacion;
                $liberada = $evaluacion->modo_resultados === 'inmediato'
                    || $evaluacion->resultados_liberados_at
                    || ($evaluacion->modo_resultados === 'despues_cierre' && $evaluacion->cierre_at?->isPast());

                return $intento->estado === 'enviado'
                    && $liberada
                    && $intento->preguntas->doesntContain(fn ($pregunta) => $pregunta->puntos_obtenidos === null);
            });
        }
        $filas = $intentos->map(fn (AulaEvaluacionIntento $intento) => [
            'codigo' => $intento->matricula?->estudiante?->codigo_estudiante ?? $intento->matricula?->codigo_matricula,
            'estudiante' => $intento->matricula?->estudiante?->persona?->nombre_completo,
            'evaluacion' => $intento->evaluacion?->actividad?->contenido?->titulo,
            'intento' => $intento->numero_intento,
            'estado' => str($intento->estado)->replace('_', ' ')->title()->toString(),
            'inicio' => $intento->iniciado_at?->format('d/m/Y H:i'),
            'envio' => $intento->enviado_at?->format('d/m/Y H:i'),
            'motivo' => $intento->motivo_finalizacion ? str($intento->motivo_finalizacion)->title()->toString() : null,
            'puntos' => $intento->preguntas->contains(fn ($pregunta) => $pregunta->puntos_obtenidos === null) ? null : $intento->preguntas->sum('puntos_obtenidos'),
        ])->values();

        return [[
            'codigo' => 'Código', 'estudiante' => 'Estudiante', 'evaluacion' => 'Evaluación', 'intento' => 'Intento',
            'estado' => 'Estado', 'inicio' => 'Inicio', 'envio' => 'Envío', 'motivo' => 'Finalización', 'puntos' => 'Puntos obtenidos',
        ], $filas];
    }

    private function matriculasAutorizadas(AulaVirtual $aula, User $user, bool $esDocente): Collection
    {
        if ($esDocente) {
            return Matricula::withTrashed()
                ->where('grupo_id', $aula->grupo_id)
                ->whereNotNull('aprobada_at')
                ->with('estudiante.persona')
                ->orderBy('id')->get();
        }
        $estudiante = $this->resolver->estudiante($user);
        if (! $estudiante) {
            return collect();
        }

        return Matricula::query()
            ->where('grupo_id', $aula->grupo_id)
            ->where('estudiante_id', $estudiante->id)
            ->whereIn('estado', ['activa', 'finalizada'])
            ->with('estudiante.persona')->get();
    }
}
