<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaVirtual;
use App\Models\Grupo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GestionarCicloVidaAulaService
{
    private const ORDEN_ESTADOS = [
        'preparacion' => 0,
        'activa' => 1,
        'cerrada' => 2,
        'archivada' => 3,
    ];

    public function ejecutar(AulaVirtual $aula): AulaVirtual
    {
        return DB::transaction(function () use ($aula): AulaVirtual {
            $grupo = Grupo::query()
                ->with('periodoAcademico')
                ->lockForUpdate()
                ->findOrFail($aula->grupo_id);

            $aulaBloqueada = AulaVirtual::query()
                ->where('grupo_id', $grupo->id)
                ->lockForUpdate()
                ->findOrFail($aula->getKey());

            return $this->actualizarBloqueada($aulaBloqueada, $grupo);
        }, 3);
    }

    public function actualizarBloqueada(AulaVirtual $aula, Grupo $grupo): AulaVirtual
    {
        $ahora = now();
        $objetivo = $this->estadoObjetivo($grupo, $ahora);

        if ($aula->estado === 'preparacion' && $objetivo === 'activa'
            && ! Grupo::query()->whereKey($grupo->id)->matriculaHabilitadaCampus()->exists()) {
            return $aula->fresh();
        }

        if (self::ORDEN_ESTADOS[$objetivo] < self::ORDEN_ESTADOS[$aula->estado]) {
            return $aula->fresh();
        }

        $cambios = [];
        $accesoHasta = $this->accesoEstudiantesHasta($grupo);

        if ($objetivo !== $aula->estado) {
            $cambios['estado'] = $objetivo;
        }

        if (self::ORDEN_ESTADOS[$objetivo] >= self::ORDEN_ESTADOS['activa'] && ! $aula->activada_at) {
            $cambios['activada_at'] = $ahora;
        }

        if (self::ORDEN_ESTADOS[$objetivo] >= self::ORDEN_ESTADOS['cerrada']) {
            $cambios['acceso_estudiantes_hasta'] = $accesoHasta;

            if (! $aula->cerrada_at) {
                $cambios['cerrada_at'] = $ahora;
            }
        }

        if ($objetivo === 'archivada' && ! $aula->archivada_at) {
            $cambios['archivada_at'] = $ahora;
        }

        if ($cambios !== []) {
            $aula->update($cambios);
        }

        return $aula->fresh();
    }

    private function estadoObjetivo(Grupo $grupo, Carbon $ahora): string
    {
        $hoy = $ahora->copy()->startOfDay();

        if ($grupo->fecha_inicio && $hoy->lt($grupo->fecha_inicio->copy()->startOfDay())) {
            return 'preparacion';
        }

        if (! $grupo->fecha_fin || $hoy->lte($grupo->fecha_fin->copy()->startOfDay())) {
            return 'activa';
        }

        $accesoHasta = $this->accesoEstudiantesHasta($grupo);

        return $accesoHasta && $ahora->lte($accesoHasta)
            ? 'cerrada'
            : 'archivada';
    }

    private function accesoEstudiantesHasta(Grupo $grupo): ?Carbon
    {
        if (! $grupo->fecha_fin) {
            return null;
        }

        $dias = $grupo->periodoAcademico?->dias_acceso_post_cierre ?? 30;

        return $grupo->fecha_fin->copy()->endOfDay()->addDays($dias);
    }
}
