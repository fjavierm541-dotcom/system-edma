<?php

namespace App\Services\Campus\Excepciones;

use App\Models\AulaEvaluacion;
use App\Models\AulaTarea;
use App\Models\AulaVirtual;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CondicionesIndividualesCampusService
{
    public static function limiteAula(AulaVirtual $aula): ?CarbonInterface
    {
        return collect([$aula->grupoHistorico?->fecha_fin?->copy()->endOfDay(), $aula->acceso_estudiantes_hasta])
            ->filter()->sortBy(fn ($fecha) => $fecha->timestamp)->first();
    }

    public static function tarea(AulaTarea $tarea, iterable $excepciones, AulaVirtual $aula): array
    {
        $vigentes = collect($excepciones)->whereNull('revocado_at');
        $limite = self::ampliar($tarea->fecha_limite, $vigentes, 'fecha_limite_autorizada');
        $cierreOrdinario = $tarea->cierre_entregas ?? ($tarea->permite_tardias ? null : $tarea->fecha_limite);
        $cierre = self::ampliar($cierreOrdinario, $vigentes, 'cierre_autorizado');
        if ($cierre && $limite && $limite->gt($cierre)) {
            $cierre = $limite;
        }
        $tope = self::limiteAula($aula);

        return [
            'desde' => $tarea->disponible_desde,
            'limite' => self::acotar($limite, $tope),
            'cierre' => self::acotar($cierre, $tope),
            'cierre_efectivo' => self::acotar($cierre, $tope) ?? $tope,
            'intentos' => $tarea->intentos_maximos === null ? null : $tarea->intentos_maximos + (int) $vigentes->sum('intentos_adicionales'),
            'reenvio' => $tarea->permite_reenvio || $vigentes->contains('autoriza_reenvio', true),
            'individual' => $vigentes->isNotEmpty(),
        ];
    }

    public static function evaluacion(AulaEvaluacion $evaluacion, iterable $excepciones, AulaVirtual $aula): array
    {
        $vigentes = collect($excepciones)->whereNull('revocado_at');
        $desde = $evaluacion->disponible_desde;
        if ($desde) {
            $desde = $vigentes->pluck('disponible_desde_autorizado')->filter()->push($desde)
                ->sortBy(fn ($fecha) => $fecha->timestamp)->first();
        }
        $tope = self::limiteAula($aula);
        $cierre = self::acotar(self::ampliar($evaluacion->cierre_at, $vigentes, 'cierre_autorizado'), $tope);

        return [
            'desde' => $desde,
            'cierre' => $cierre,
            'cierre_efectivo' => $cierre ?? $tope,
            'intentos' => $evaluacion->intentos_maximos === null ? null : $evaluacion->intentos_maximos + (int) $vigentes->sum('intentos_adicionales'),
            'duracion' => $evaluacion->duracion_minutos === null ? null : $evaluacion->duracion_minutos + (int) $vigentes->sum('minutos_adicionales'),
            'individual' => $vigentes->isNotEmpty(),
        ];
    }

    public static function fechaTarea(AulaTarea $tarea, array $condiciones, AulaVirtual $aula): ?CarbonInterface
    {
        $general = self::tarea($tarea, [], $aula);
        if ($condiciones['individual'] && $condiciones['cierre_efectivo']
            && $general['cierre_efectivo'] && $condiciones['cierre_efectivo']->gt($general['cierre_efectivo'])) {
            return $condiciones['cierre_efectivo'];
        }
        return $condiciones['limite'] ?? $tarea->disponible_desde;
    }

    /** Fechas individualizadas distintas del evento principal. */
    public static function fechasAdicionales(AulaTarea|AulaEvaluacion $actividad, array $condiciones, ?CarbonInterface $principal): array
    {
        if (! $condiciones['individual']) {
            return [];
        }
        $esEvaluacion = $actividad instanceof AulaEvaluacion;
        $fecha = $esEvaluacion ? $condiciones['desde'] : $condiciones['limite'];
        $general = $esEvaluacion ? $actividad->disponible_desde : $actividad->fecha_limite;
        if (! $fecha || ($general && $fecha->eq($general)) || ($principal && $fecha->eq($principal))) {
            return [];
        }
        return [($esEvaluacion ? 'Apertura individual' : 'Fecha límite individual') => $fecha];
    }

    private static function ampliar(?CarbonInterface $general, Collection $vigentes, string $campo): ?CarbonInterface
    {
        if (! $general) {
            return null;
        }
        return $vigentes->pluck($campo)->filter()->push($general)->sortByDesc(fn ($fecha) => $fecha->timestamp)->first();
    }

    private static function acotar(?CarbonInterface $fecha, ?CarbonInterface $tope): ?CarbonInterface
    {
        return $fecha && $tope && $fecha->gt($tope) ? $tope : $fecha;
    }
}
