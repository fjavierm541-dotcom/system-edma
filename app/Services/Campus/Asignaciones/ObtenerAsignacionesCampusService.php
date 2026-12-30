<?php

namespace App\Services\Campus\Asignaciones;

use App\Models\AulaEvaluacion;
use App\Services\Campus\Tareas\DisponibilidadEntrega;
use App\Models\AulaTarea;
use App\Models\AulaTareaEntrega;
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
        // Los filtros afectan al listado, nunca al resumen de navegación de este usuario.
        $clave = self::class.':'.$user->id;
        $contexto = request()->attributes->get($clave);
        if ($contexto === null) {
            $contexto = $this->consultar($user);
            request()->attributes->set($clave, $contexto);
        }
        $aulas = $contexto['aulas'];
        if ($aulaId !== null && ! $aulas->contains('id', $aulaId)) {
            abort(403);
        }
        if ($aulaId || $tipo || filled($buscar)) {
            $contexto['asignaciones'] = $contexto['asignaciones']
                ->when($aulaId, fn ($items) => $items->where('aula_id', $aulaId))
                ->when($tipo, fn ($items) => $items->filter(fn ($item) =>
                    $item['tipo'] === $tipo || $item['categoria'] === $tipo
                ))
                ->when(filled($buscar), fn ($items) => $items->filter(fn ($item) =>
                    str($item['titulo'])->contains(trim($buscar), true)
                ))->values();
        }

        return $contexto;
    }

    private function consultar(User $user): array
    {
        $aulas = $this->aulasAutorizadas->ejecutar($user);
        $esDocente = $this->resolver->docente($user) !== null;
        $ids = $aulas->pluck('id');
        $mapa = $aulas->keyBy('id');
        $asignaciones = collect();
        $matriculas = collect();

        if (! $esDocente && ($estudiante = $this->resolver->estudiante($user))) {
            $matriculas = Matricula::query()
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('grupo_id', $aulas->pluck('grupo_id'))
                ->whereIn('estado', ['activa', 'finalizada'])
                ->get()
                ->keyBy('grupo_id');
        }
        $matriculaIds = $matriculas->pluck('id');

        if ($ids->isNotEmpty()) {
            AulaTarea::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->with('actividad.contenido.seccion')
                ->when(! $esDocente, fn ($query) => $query->with([
                    'modalidades',
                    'entregas' => fn ($entregas) => $entregas->whereIn('matricula_id', $matriculaIds),
                    'entregas.versiones:id,aula_tarea_entrega_id,numero_intento,estado,calificada_at,devuelta_at',
                    'entregas.excepciones',
                ]))
                ->get()
                ->each(function (AulaTarea $tarea) use ($asignaciones, $mapa, $matriculas, $esDocente): void {
                    $contenido = $tarea->actividad->contenido;
                    $aulaId = (int) $contenido->seccion->aula_virtual_id;
                    $matricula = $matriculas->get($mapa->get($aulaId)?->grupo_id);
                    $aula = $mapa->get($aulaId);
                    $entrega = $esDocente ? null : $tarea->entregas->firstWhere('matricula_id', $matricula?->id);
                    $condiciones = CondicionesIndividualesCampusService::tarea($tarea, $entrega?->excepciones ?? [], $aula);
                    $fecha = $esDocente ? ($tarea->fecha_limite ?? $tarea->disponible_desde) : CondicionesIndividualesCampusService::fechaTarea($tarea, $condiciones, $aula);
                    $puedeEntregar = ! $esDocente && $matricula && DisponibilidadEntrega::permite($aula, $tarea, $entrega, $condiciones);
                    $condiciones['editable'] = $puedeEntregar && $entrega?->versiones->contains('estado', 'borrador');
                    $asignaciones->push([
                        'requiere_accion' => $puedeEntregar && $this->necesitaEnvio($entrega),
                        'tarea' => $tarea, 'condiciones' => $condiciones,
                        'accion' => $esDocente ? 'Revisar tarea' : DisponibilidadEntrega::accion($puedeEntregar, $entrega),
                        'tipo' => 'tarea', 'categoria' => 'tarea', 'tipo_etiqueta' => 'Tarea', 'titulo' => $contenido->titulo,
                        'descripcion' => $contenido->descripcion, 'fecha' => $fecha,
                        'individual' => $condiciones['individual'], 'fechas_adicionales' => CondicionesIndividualesCampusService::fechasAdicionales($tarea, $condiciones, $fecha),
                        'estado' => $contenido->estado, 'aula_id' => $aulaId,
                        'estado_visual' => $this->estadoTarea($tarea, $matricula?->id, $esDocente, $condiciones),
                        'aula' => $mapa->get($aulaId)?->grupoHistorico?->nombre ?? "Aula {$aulaId}",
                        'url' => route('campus.aulas.tareas.show', [$aulaId, $tarea]),
                    ]);
                });
        }

        if ($ids->isNotEmpty()) {
            AulaEvaluacion::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->with('actividad.contenido.seccion')
                ->when(! $esDocente, fn ($query) => $query->with([
                    'intentos' => fn ($intentos) => $intentos->whereIn('matricula_id', $matriculaIds)
                        ->select(['id', 'aula_evaluacion_id', 'matricula_id', 'estado', 'numero_intento', 'vence_at'])
                        ->withExists(['preguntas', 'preguntas as sin_revisar' => fn ($q) => $q->whereNull('puntos_obtenidos')]),
                    'excepciones' => fn ($excepciones) => $excepciones->whereIn('matricula_id', $matriculaIds)->whereNull('revocado_at'),
                ]))
                ->get()
                ->each(function (AulaEvaluacion $evaluacion) use ($asignaciones, $mapa, $matriculas, $esDocente): void {
                    $contenido = $evaluacion->actividad->contenido;
                    $aulaId = (int) $contenido->seccion->aula_virtual_id;
                    $matricula = $matriculas->get($mapa->get($aulaId)?->grupo_id);
                    $aula = $mapa->get($aulaId);
                    $excepciones = $esDocente ? [] : $evaluacion->excepciones->where('matricula_id', $matricula?->id);
                    $condiciones = CondicionesIndividualesCampusService::evaluacion($evaluacion, $excepciones, $aula);
                    $fecha = $esDocente ? ($evaluacion->cierre_at ?? $evaluacion->disponible_desde) : ($condiciones['cierre'] ?? $condiciones['desde']);
                    $asignaciones->push([
                        'requiere_accion' => ! $esDocente && $matricula && $aula->estado === 'activa'
                            && $this->necesitaIntento($evaluacion, $matricula->id, $condiciones),
                        'tipo' => 'evaluacion', 'categoria' => $evaluacion->actividad->categoria, 'tipo_etiqueta' => str($evaluacion->actividad->categoria)->title()->toString(), 'condiciones' => $condiciones, 'accion' => $esDocente ? 'Gestionar evaluación' : 'Ver evaluación', 'titulo' => $contenido->titulo,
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

    private function necesitaIntento(AulaEvaluacion $evaluacion, int $matriculaId, array $condiciones): bool
    {
        $intentos = $evaluacion->intentos->where('matricula_id', $matriculaId);
        $activo = $intentos->firstWhere('estado', 'en_curso');
        if ($activo) {
            return now()->lt($activo->vence_at);
        }

        // Una repetición opcional después del envío no es trabajo pendiente.
        return ! $intentos->contains('estado', 'enviado')
            && (! $condiciones['desde'] || now()->gte($condiciones['desde']))
            && (! $condiciones['cierre_efectivo'] || now()->lt($condiciones['cierre_efectivo']))
            && ($condiciones['intentos'] === null || $intentos->count() < $condiciones['intentos']);
    }

    private function necesitaEnvio(?AulaTareaEntrega $entrega): bool
    {
        $ultima = $entrega?->versiones->sortByDesc('numero_intento')->first();

        return ! $ultima || $ultima->estado === 'borrador' || $ultima->devuelta_at !== null;
    }

    /** @return array{clave: string, etiqueta: string, icono: string} */
    private function estadoTarea(AulaTarea $tarea, ?int $matriculaId, bool $esDocente, array $condiciones): array
    {
        if (! $esDocente && $matriculaId) {
            $entrega = $tarea->entregas->firstWhere('matricula_id', $matriculaId);
            if ($condiciones['editable'] ?? false) {
                return $this->estado('en_curso');
            }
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
                $revisada = $intento->preguntas_exists && ! $intento->sin_revisar;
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
        if ($esDocente && $estadoContenido !== 'publicado') {
            return $this->estado('borrador');
        }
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
            'borrador' => ['clave' => $clave, 'etiqueta' => 'Borrador', 'icono' => 'bi-pencil'],
            'en_curso' => ['clave' => $clave, 'etiqueta' => 'En curso', 'icono' => 'bi-play-circle'],
            'entregada' => ['clave' => $clave, 'etiqueta' => 'Entregada', 'icono' => 'bi-send-check'],
            'en_revision' => ['clave' => $clave, 'etiqueta' => 'En revisión', 'icono' => 'bi-hourglass-split'],
            'calificada' => ['clave' => $clave, 'etiqueta' => 'Calificada', 'icono' => 'bi-patch-check'],
            'vencida' => ['clave' => $clave, 'etiqueta' => 'Vencida', 'icono' => 'bi-calendar-x'],
            default => ['clave' => 'pendiente', 'etiqueta' => 'Pendiente', 'icono' => 'bi-clock'],
        };
    }
}
