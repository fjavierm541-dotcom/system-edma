<?php

namespace App\Services\Campus\Calendario;

use App\Models\AulaEvaluacion;
use App\Models\AulaSesionClase;
use App\Models\AulaTarea;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Aulas\ObtenerAulasAutorizadasCampusService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ObtenerCalendarioCampusService
{
    public function __construct(
        private readonly ObtenerAulasAutorizadasCampusService $aulasAutorizadas,
        private readonly ResolverActorCampusService $resolver
    ) {}

    /** @return array{aulas: Collection, eventos: Collection, eventos_mes: Collection, proximos: Collection, es_docente: bool} */
    public function ejecutar(User $user, CarbonInterface $mes, ?int $aulaId, ?string $tipo): array
    {
        $aulas = $this->aulasAutorizadas->ejecutar($user);
        if ($aulaId !== null && ! $aulas->contains('id', $aulaId)) {
            abort(403);
        }

        $esDocente = $this->resolver->docente($user) !== null;
        $seleccionadas = $aulaId ? $aulas->where('id', $aulaId) : $aulas;
        $ids = $seleccionadas->pluck('id');
        $mapaAulas = $seleccionadas->keyBy('id');
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();
        $finConsulta = $fin->greaterThan(now()->copy()->addDays(60)) ? $fin : now()->copy()->addDays(60);
        $eventos = collect();
        $matriculas = collect();
        if (! $esDocente && ($estudiante = $this->resolver->estudiante($user))) {
            $matriculas = Matricula::query()->where('estudiante_id', $estudiante->id)->whereIn('grupo_id', $seleccionadas->pluck('grupo_id'))
                ->whereIn('estado', ['activa', 'finalizada'])->get()->keyBy('grupo_id');
        }
        $matriculaIds = $matriculas->pluck('id');

        if ($ids->isNotEmpty() && (! $tipo || $tipo === 'tarea')) {
            AulaTarea::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->where(fn ($query) => $query
                    ->whereBetween('fecha_limite', [$inicio, $finConsulta])
                    ->orWhere(fn ($alternativa) => $alternativa->whereNull('fecha_limite')->whereBetween('disponible_desde', [$inicio, $finConsulta]))
                    ->when(! $esDocente, fn ($q) => $q->orWhereHas('entregas', fn ($entregas) => $entregas->whereIn('matricula_id', $matriculaIds)->whereHas('excepciones', fn ($excepciones) => $excepciones->whereNull('revocado_at')))))
                ->with(['actividad.contenido.seccion', 'entregas' => fn ($query) => $query->whereIn('matricula_id', $matriculaIds), 'entregas.excepciones'])
                ->get()
                ->each(function (AulaTarea $tarea) use ($eventos, $mapaAulas, $matriculas, $esDocente, $inicio, $finConsulta): void {
                    $aulaId = (int) $tarea->actividad->contenido->seccion->aula_virtual_id;
                    $fecha = $tarea->fecha_limite ?? $tarea->disponible_desde;
                    $aula = $mapaAulas->get($aulaId);
                    if (! $esDocente) {
                        $entrega = $tarea->entregas->firstWhere('matricula_id', $matriculas->get($aula->grupo_id)?->id);
                        $condiciones = CondicionesIndividualesCampusService::tarea($tarea, $entrega?->excepciones ?? [], $aula);
                        $fecha = CondicionesIndividualesCampusService::fechaTarea($tarea, $condiciones, $aula);
                        foreach (CondicionesIndividualesCampusService::fechasAdicionales($tarea, $condiciones, $fecha) as $etiqueta => $adicional) {
                            if ($adicional->betweenIncluded($inicio, $finConsulta)) {
                                $eventos->push($this->evento('tarea', $etiqueta, $etiqueta.': '.$tarea->actividad->contenido->titulo, $adicional, $aula, route('campus.aulas.tareas.show', [$aulaId, $tarea])));
                            }
                        }
                    }
                    if ($fecha?->betweenIncluded($inicio, $finConsulta)) $eventos->push($this->evento('tarea', 'Tarea', $tarea->actividad->contenido->titulo, $fecha, $aula, route('campus.aulas.tareas.show', [$aulaId, $tarea])));
                });
        }

        if ($ids->isNotEmpty() && (! $tipo || $tipo === 'evaluacion')) {
            AulaEvaluacion::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->when(! $esDocente, fn ($query) => $query
                    ->whereHas('actividad.contenido', fn ($contenido) => $contenido->where('estado', 'publicado'))
                    ->whereHas('actividad.contenido.seccion', fn ($seccion) => $seccion->where('estado', 'publicada')))
                ->where(fn ($query) => $query
                    ->whereBetween('cierre_at', [$inicio, $finConsulta])
                    ->orWhere(fn ($alternativa) => $alternativa->whereNull('cierre_at')->whereBetween('disponible_desde', [$inicio, $finConsulta]))
                    ->when(! $esDocente, fn ($q) => $q->orWhereHas('excepciones', fn ($excepciones) => $excepciones->whereIn('matricula_id', $matriculaIds)->whereNull('revocado_at'))))
                ->with(['actividad.contenido.seccion', 'excepciones' => fn ($query) => $query->whereIn('matricula_id', $matriculaIds)->whereNull('revocado_at')])
                ->get()
                ->each(function (AulaEvaluacion $evaluacion) use ($eventos, $mapaAulas, $matriculas, $esDocente, $inicio, $finConsulta): void {
                    $aulaId = (int) $evaluacion->actividad->contenido->seccion->aula_virtual_id;
                    $fecha = $evaluacion->cierre_at ?? $evaluacion->disponible_desde;
                    $aula = $mapaAulas->get($aulaId);
                    if (! $esDocente) {
                        $condiciones = CondicionesIndividualesCampusService::evaluacion($evaluacion, $evaluacion->excepciones->where('matricula_id', $matriculas->get($aula->grupo_id)?->id), $aula);
                        $fecha = $condiciones['cierre'] ?? $condiciones['desde'];
                        foreach (CondicionesIndividualesCampusService::fechasAdicionales($evaluacion, $condiciones, $fecha) as $etiqueta => $adicional) {
                            if ($adicional->betweenIncluded($inicio, $finConsulta)) {
                                $eventos->push($this->evento('evaluacion', $etiqueta, $etiqueta.': '.$evaluacion->actividad->contenido->titulo, $adicional, $aula, route('campus.aulas.evaluaciones.show', [$aulaId, $evaluacion])));
                            }
                        }
                    }
                    if ($fecha?->betweenIncluded($inicio, $finConsulta)) $eventos->push($this->evento('evaluacion', 'Evaluación', $evaluacion->actividad->contenido->titulo, $fecha, $aula, route('campus.aulas.evaluaciones.show', [$aulaId, $evaluacion])));
                });
        }

        if ($ids->isNotEmpty() && (! $tipo || $tipo === 'sesion')) {
            $consulta = AulaSesionClase::query()
                ->whereIn('aula_virtual_id', $ids)
                ->where('estado', '<>', 'cancelada')
                ->whereBetween('inicio_at', [$inicio, $finConsulta]);
            if (! $esDocente) {
                $consulta->whereHas('asistencias', fn ($query) => $query->whereIn('matricula_id', $matriculaIds));
            }
            $consulta->get()->each(function (AulaSesionClase $sesion) use ($eventos, $mapaAulas): void {
                $eventos->push($this->evento('sesion', 'Sesión de clase', $sesion->observaciones ?: 'Sesión de clase', $sesion->inicio_at, $mapaAulas->get($sesion->aula_virtual_id), route('campus.aulas.asistencia.show', [$sesion->aula_virtual_id, $sesion])));
            });
        }

        $eventos = $eventos->filter()->sortBy('fecha')->values();

        return [
            'aulas' => $aulas,
            'eventos' => $eventos,
            'eventos_mes' => $eventos->filter(fn ($evento) => $evento['fecha']->betweenIncluded($inicio, $fin))->values(),
            'proximos' => $eventos->filter(fn ($evento) => $evento['fecha']->gte(now()))->take(10)->values(),
            'es_docente' => $esDocente,
        ];
    }

    private function evento(string $tipo, string $tipoEtiqueta, string $titulo, ?CarbonInterface $fecha, $aula, string $url): ?array
    {
        if (! $fecha || ! $aula) {
            return null;
        }

        return [
            'tipo' => $tipo,
            'tipo_etiqueta' => $tipoEtiqueta,
            'titulo' => $titulo,
            'fecha' => $fecha->copy()->timezone(config('app.timezone')),
            'aula_id' => $aula->id,
            'aula' => $aula->grupoHistorico?->nombre ?? "Aula {$aula->id}",
            'url' => $url,
        ];
    }
}
