<?php

namespace App\Services\Campus\Calendario;

use App\Models\AulaEvaluacionIntento;
use App\Models\AulaTareaEntregaVersion;
use App\Models\User;
use App\Services\Campus\Asignaciones\ObtenerAsignacionesCampusService;

final class IndicadoresAcademicosService
{
    public function __construct(
        private readonly ObtenerAsignacionesCampusService $asignaciones,
        private readonly ObtenerCalendarioCampusService $calendario
    ) {}

    /** @return array{cantidad:int, descripcion:string, proximos:bool} */
    public function ejecutar(User $usuario): array
    {
        $contexto = $this->asignaciones->ejecutar($usuario);
        $actividades = $contexto['asignaciones'];
        if ($contexto['es_docente']) {
            // Las aulas archivadas admiten consulta histórica, pero no revisión.
            $ids = $contexto['aulas']->whereIn('estado', ['preparacion', 'activa', 'cerrada'])->pluck('id');
            $entregas = $ids->isEmpty() ? 0 : AulaTareaEntregaVersion::pendientesDeRevision($ids)->count();
            $intentos = $ids->isEmpty() ? 0 : AulaEvaluacionIntento::query()
                ->where('estado', 'enviado')
                ->whereHas('evaluacion.actividad.contenido.seccion', fn ($query) => $query->whereIn('aula_virtual_id', $ids))
                ->whereHas('preguntas', fn ($query) => $query->whereNull('puntos_obtenidos'))
                ->count();
            $cantidad = $entregas + $intentos;
            $descripcion = "Pendientes de revisión: {$entregas} entregas y {$intentos} intentos.";
        } else {
            $cantidad = $actividades->where('requiere_accion', true)->count();
            $descripcion = "Asignaciones disponibles que requieren tu atención: {$cantidad}.";
        }

        return [
            'cantidad' => $cantidad,
            'descripcion' => $descripcion,
            'proximos' => $this->calendario->proximos($this->calendario->eventos($actividades))->isNotEmpty(),
        ];
    }
}
