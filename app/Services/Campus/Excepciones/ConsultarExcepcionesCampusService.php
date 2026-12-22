<?php

namespace App\Services\Campus\Excepciones;

use App\Models\AulaEvaluacion;
use App\Models\AulaTarea;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use Illuminate\Http\Request;

class ConsultarExcepcionesCampusService
{
    public function panel(Request $request, AulaVirtual $aula, AulaTarea|AulaEvaluacion $actividad, bool $puedeGestionar = true): array
    {
        $evaluacion = $actividad instanceof AulaEvaluacion;
        $historicas = $evaluacion ? $actividad->excepciones()->pluck('matricula_id')
            : $actividad->entregas()->whereHas('excepciones')->pluck('matricula_id');
        $matriculas = Matricula::query()->withTrashed()
            ->where(fn ($query) => $query->where(fn ($vigentes) => $vigentes->where('grupo_id', $aula->grupo_id)
                ->whereIn('estado', ['activa', 'finalizada'])->whereNull('deleted_at'))
                ->orWhereIn('id', $historicas))
            ->with(['estudiante' => fn ($query) => $query->withTrashed(), 'estudiante.persona' => fn ($query) => $query->withTrashed()])
            ->get()->sortBy(fn ($matricula) => $matricula->estudiante?->persona?->nombre_completo)->values();
        $ids = $matriculas->pluck('id');
        if ($evaluacion) {
            $porMatricula = $actividad->excepciones()->whereIn('matricula_id', $ids)->with(['autorizadoPor.persona', 'revocadoPor.persona'])->get()->groupBy('matricula_id');
        } else {
            $porMatricula = $actividad->entregas()->whereIn('matricula_id', $ids)->with(['excepciones.autorizadoPor.persona', 'excepciones.revocadoPor.persona'])->get()
                ->mapWithKeys(fn ($entrega) => [$entrega->matricula_id => $entrega->excepciones]);
        }
        $id = $request->integer('matricula_excepcion');
        $seleccion = $id ? $matriculas->firstWhere('id', $id) : null;
        abort_if($id && ! $seleccion, 404);
        $entrada = $request->query('buscar_excepcion', '');
        $buscar = is_string($entrada) ? trim(mb_substr($entrada, 0, 100)) : '';
        $listado = $matriculas->filter(fn ($matricula) => $buscar === '' || $matricula->id === $id
            || mb_stripos($matricula->estudiante?->persona?->nombre_completo ?? '', $buscar) !== false
            || mb_stripos($matricula->estudiante?->codigo_estudiante ?? '', $buscar) !== false)->values();
        $historial = $porMatricula->get($id, collect())->sortByDesc('id')->values();
        $editar = $request->integer('editar_excepcion');
        $edicion = $editar ? $historial->whereNull('revocado_at')->firstWhere('id', $editar) : null;
        abort_if($editar && ! $edicion, 404);
        $puedeEditar = $puedeGestionar && $seleccion && ! $seleccion->trashed()
            && (int) $seleccion->grupo_id === (int) $aula->grupo_id && in_array($seleccion->estado, ['activa', 'finalizada'], true);
        abort_if($editar && ! $puedeEditar, 403);
        $general = $evaluacion ? CondicionesIndividualesCampusService::evaluacion($actividad, [], $aula) : CondicionesIndividualesCampusService::tarea($actividad, [], $aula);
        $efectiva = $evaluacion ? CondicionesIndividualesCampusService::evaluacion($actividad, $historial, $aula) : CondicionesIndividualesCampusService::tarea($actividad, $historial, $aula);
        $prefijo = $evaluacion ? 'campus.aulas.evaluaciones' : 'campus.aulas.tareas';

        return compact('evaluacion', 'actividad', 'listado', 'porMatricula', 'seleccion', 'buscar', 'historial', 'edicion', 'general', 'efectiva', 'prefijo', 'puedeEditar');
    }
}
