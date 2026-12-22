<?php

namespace App\Services\Campus\Asignaciones;

use App\Models\AulaEvaluacion;
use App\Models\AulaTarea;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\ObtenerAulasAutorizadasCampusService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;
use Illuminate\Support\Collection;

class ObtenerAsignacionesCampusService
{
    public function __construct(
        private readonly ObtenerAulasAutorizadasCampusService $aulasAutorizadas,
        private readonly ResolverActorCampusService $resolver
    ) {}

    /** @return array{aulas: Collection, asignaciones: Collection, es_docente: bool} */
    public function ejecutar(User $user, ?int $aulaId = null, ?string $tipo = null, ?string $buscar = null): array
    {
        $aulas = $this->aulasAutorizadas->ejecutar($user);
        if ($aulaId !== null && ! $aulas->contains('id', $aulaId)) {
            abort(403);
        }
        $esDocente = $this->resolver->docente($user) !== null;
        $seleccionadas = $aulaId ? $aulas->where('id', $aulaId) : $aulas;
        $ids = $seleccionadas->pluck('id');
        $mapa = $seleccionadas->keyBy('id');
        $asignaciones = collect();
        $matriculas = collect();

        if (! $esDocente && ($estudiante = $this->resolver->estudiante($user))) {
            $matriculas = Matricula::query()
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('grupo_id', $seleccionadas->pluck('grupo_id'))
                ->whereIn('estado', ['activa', 'finalizada'])
                ->get()
                ->keyBy('grupo_id');
        }
        $matriculaIds = $matriculas->pluck('id');

        if ($ids->isNotEmpty() && (! $tipo || $tipo === 'tarea')) {
            AulaTarea::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->when(filled($buscar), fn ($query) => $query->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('titulo', 'like', '%'.trim($buscar).'%')))
                ->with(['actividad.contenido.seccion', 'entregas' => fn ($query) => $query->whereIn('matricula_id', $matriculaIds), 'entregas.versiones', 'entregas.excepciones'])
                ->get()
                ->each(function (AulaTarea $tarea) use ($asignaciones, $mapa, $matriculas, $esDocente): void {
                    $contenido = $tarea->actividad->contenido;
                    $aulaId = (int) $contenido->seccion->aula_virtual_id;
                    $matricula = $matriculas->get($mapa->get($aulaId)?->grupo_id);
                    $aula = $mapa->get($aulaId);
                    $entrega = $tarea->entregas->firstWhere('matricula_id', $matricula?->id);
                    $condiciones = CondicionesIndividualesCampusService::tarea($tarea, $entrega?->excepciones ?? [], $aula);
                    $fecha = $esDocente ? ($tarea->fecha_limite ?? $tarea->disponible_desde) : CondicionesIndividualesCampusService::fechaTarea($tarea, $condiciones, $aula);
                    $asignaciones->push([
                        'tipo' => 'tarea', 'tipo_etiqueta' => 'Tarea', 'titulo' => $contenido->titulo,
                        'descripcion' => $contenido->descripcion, 'fecha' => $fecha,
                        'individual' => $condiciones['individual'], 'fechas_adicionales' => CondicionesIndividualesCampusService::fechasAdicionales($tarea, $condiciones, $fecha),
                        'estado' => $contenido->estado, 'aula_id' => $aulaId,
                        'estado_visual' => $this->estadoTarea($tarea, $matricula?->id, $esDocente, $condiciones),
                        'aula' => $mapa->get($aulaId)?->grupoHistorico?->nombre ?? "Aula {$aulaId}",
                        'url' => route('campus.aulas.tareas.show', [$aulaId, $tarea]),
                    ]);
                });
        }

        if ($ids->isNotEmpty() && (! $tipo || $tipo === 'evaluacion')) {
            AulaEvaluacion::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->when(filled($buscar), fn ($query) => $query->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('titulo', 'like', '%'.trim($buscar).'%')))
                ->with(['actividad.contenido.seccion', 'intentos' => fn ($query) => $query->whereIn('matricula_id', $matriculaIds), 'intentos.preguntas', 'excepciones' => fn ($query) => $query->whereIn('matricula_id', $matriculaIds)->whereNull('revocado_at')])
                ->get()
                ->each(function (AulaEvaluacion $evaluacion) use ($asignaciones, $mapa, $matriculas, $esDocente): void {
                    $contenido = $evaluacion->actividad->contenido;
                    $aulaId = (int) $contenido->seccion->aula_virtual_id;
                    $matricula = $matriculas->get($mapa->get($aulaId)?->grupo_id);
                    $condiciones = CondicionesIndividualesCampusService::evaluacion($evaluacion, $evaluacion->excepciones->where('matricula_id', $matricula?->id), $mapa->get($aulaId));
                    $fecha = $esDocente ? ($evaluacion->cierre_at ?? $evaluacion->disponible_desde) : ($condiciones['cierre'] ?? $condiciones['desde']);
                    $asignaciones->push([
                        'tipo' => 'evaluacion', 'tipo_etiqueta' => 'Evaluación', 'titulo' => $contenido->titulo,
                        'descripcion' => $contenido->descripcion, 'fecha' => $fecha,
                        'individual' => $condiciones['individual'], 'fechas_adicionales' => CondicionesIndividualesCampusService::fechasAdicionales($evaluacion, $condiciones, $fecha),
                        'estado' => $contenido->estado, 'aula_id' => $aulaId,
                        'estado_visual' => $this->estadoEvaluacion($evaluacion, $matricula?->id, $esDocente, $condiciones),
                        'aula' => $mapa->get($aulaId)?->grupoHistorico?->nombre ?? "Aula {$aulaId}",
                        'url' => route('campus.aulas.evaluaciones.show', [$aulaId, $evaluacion]),
                    ]);
                });
        }

        $asignaciones = $asignaciones->sortBy(function (array $asignacion): string {
            $sinFecha = $asignacion['fecha'] ? '0' : '1';
            $fecha = $asignacion['fecha']?->format('YmdHis') ?? '99999999999999';
            return $sinFecha.$fecha.$asignacion['titulo'];
        })->values();

        return compact('aulas', 'asignaciones') + ['es_docente' => $esDocente];
    }

    /** @return array{clave: string, etiqueta: string, icono: string} */
    private function estadoTarea(AulaTarea $tarea, ?int $matriculaId, bool $esDocente, array $condiciones): array
    {
        if (! $esDocente && $matriculaId) {
            $entrega = $tarea->entregas->firstWhere('matricula_id', $matriculaId);
            $version = $entrega?->versiones
                ->where('estado', 'enviada')->sortByDesc('numero_intento')->first();
            if ($version?->calificada_at) {
                return $this->estado('calificada');
            }
            if ($version) {
                return $this->estado('en_revision');
            }
        }

        return $this->estadoPorDisponibilidad(
            $tarea->actividad->contenido->estado,
            $tarea->disponible_desde,
            $condiciones['cierre_efectivo'],
            $esDocente
        );
    }

    /** @return array{clave: string, etiqueta: string, icono: string} */
    private function estadoEvaluacion(AulaEvaluacion $evaluacion, ?int $matriculaId, bool $esDocente, array $condiciones): array
    {
        $inicio = $condiciones['desde'];
        $cierre = $condiciones['cierre_efectivo'];
        if (! $esDocente && $matriculaId) {
            $intento = $evaluacion->intentos->where('matricula_id', $matriculaId)->sortByDesc('numero_intento')->first();
            if ($intento?->estado === 'en_curso') {
                return $this->estado('en_curso');
            }
            if ($intento?->estado === 'enviado') {
                $revisada = $intento->preguntas->isNotEmpty()
                    && $intento->preguntas->every(fn ($pregunta) => $pregunta->puntos_obtenidos !== null);
                $publicable = $revisada && match ($evaluacion->modo_resultados) {
                    'inmediato' => true,
                    'manual' => $evaluacion->resultados_liberados_at !== null,
                    default => $cierre?->isPast() ?? false,
                };

                return $this->estado($publicable ? 'calificada' : ($revisada ? 'entregada' : 'en_revision'));
            }
        }

        return $this->estadoPorDisponibilidad(
            $evaluacion->actividad->contenido->estado,
            $inicio,
            $cierre,
            $esDocente
        );
    }

    /** @return array{clave: string, etiqueta: string, icono: string} */
    private function estadoPorDisponibilidad(string $estadoContenido, mixed $inicio, mixed $cierre, bool $esDocente): array
    {
        if ($estadoContenido !== 'publicado' || ($inicio && $inicio->isFuture())) {
            return $this->estado('pendiente');
        }
        if ($cierre && $cierre->isPast()) {
            return $this->estado('vencida');
        }

        return $this->estado($esDocente ? 'en_curso' : 'pendiente');
    }

    /** @return array{clave: string, etiqueta: string, icono: string} */
    private function estado(string $clave): array
    {
        return match ($clave) {
            'en_curso' => ['clave' => $clave, 'etiqueta' => 'En curso', 'icono' => 'bi-play-circle'],
            'entregada' => ['clave' => $clave, 'etiqueta' => 'Entregada', 'icono' => 'bi-send-check'],
            'en_revision' => ['clave' => $clave, 'etiqueta' => 'En revisión', 'icono' => 'bi-hourglass-split'],
            'calificada' => ['clave' => $clave, 'etiqueta' => 'Calificada', 'icono' => 'bi-patch-check'],
            'vencida' => ['clave' => $clave, 'etiqueta' => 'Vencida', 'icono' => 'bi-calendar-x'],
            default => ['clave' => 'pendiente', 'etiqueta' => 'Pendiente', 'icono' => 'bi-clock'],
        };
    }
}
