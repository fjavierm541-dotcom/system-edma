<?php

namespace App\Services\Campus\Tareas;

use App\Models\AulaTarea;
use App\Models\AulaTareaEntrega;
use App\Models\AulaVirtual;

final class DisponibilidadEntrega
{
    public static function permite(AulaVirtual $aula, AulaTarea $tarea, ?AulaTareaEntrega $entrega, array $condiciones): bool
    {
        return self::impedimento($aula, $tarea, $entrega, $condiciones) === null;
    }

    public static function impedimento(AulaVirtual $aula, AulaTarea $tarea, ?AulaTareaEntrega $entrega, array $condiciones): ?string
    {
        if ($aula->estado !== 'activa') {
            return 'El aula no admite nuevas entregas.';
        }
        $ahora = now();
        if ($tarea->disponible_desde && $ahora->lt($tarea->disponible_desde)) {
            return 'La tarea todavía no está disponible.';
        }
        if ($condiciones['cierre_efectivo'] && $ahora->gt($condiciones['cierre_efectivo'])) {
            return 'El período de entrega ha finalizado.';
        }
        if (! $tarea->modalidades->contains(fn ($modo) => $modo->modalidad !== 'presencial')) {
            return 'La entrega es presencial.';
        }
        $versiones = $entrega?->versiones ?? collect();
        $enviadas = $versiones->where('estado', 'enviada')->count();
        if ($condiciones['intentos'] !== null && $enviadas >= $condiciones['intentos']) {
            return 'Ya utilizaste todos los intentos disponibles.';
        }
        if ($enviadas && ! $condiciones['reenvio'] && ! $versiones->contains(fn ($version) => $version->devuelta_at !== null)) {
            return 'Esta tarea no admite reenvíos voluntarios.';
        }

        return null;
    }

    public static function accion(bool $permitida, ?AulaTareaEntrega $entrega): string
    {
        if (! $permitida) {
            return 'Ver tarea';
        }

        return $entrega?->versiones->contains('estado', 'borrador') ? 'Continuar borrador' : 'Ver y entregar';
    }
}
