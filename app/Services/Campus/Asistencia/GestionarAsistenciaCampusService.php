<?php

namespace App\Services\Campus\Asistencia;

use App\Models\AulaAsistencia;
use App\Models\AulaHistorialAsistencia;
use App\Models\AulaSesionClase;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionarAsistenciaCampusService
{
    public function crearSesion(AulaVirtual $aula, User $actor, array $datos): AulaSesionClase
    {
        return DB::transaction(function () use ($aula, $actor, $datos): AulaSesionClase {
            $this->bloquearAula($aula);
            $inicio = now()->parse($datos['inicio_at']);
            $fin = now()->parse($datos['fin_at']);
            $solapa = AulaSesionClase::query()
                ->where('aula_virtual_id', $aula->id)
                ->where('estado', '<>', 'cancelada')
                ->where('inicio_at', '<', $fin)
                ->where('fin_at', '>', $inicio)
                ->lockForUpdate()
                ->exists();
            if ($solapa) {
                throw ValidationException::withMessages(['inicio_at' => 'La sesión se superpone con otra sesión del aula.']);
            }

            $sesion = AulaSesionClase::query()->create([
                'aula_virtual_id' => $aula->id,
                'inicio_at' => $inicio,
                'fin_at' => $fin,
                'estado' => 'programada',
                'observaciones' => $datos['observaciones'] ?? null,
                'creado_por' => $actor->id,
            ]);
            $this->generarListado($aula, $sesion);

            return $sesion->fresh('asistencias');
        }, 3);
    }

    public function registrar(AulaVirtual $aula, AulaSesionClase $sesion, User $actor, array $registros, string $motivo): void
    {
        DB::transaction(function () use ($aula, $sesion, $actor, $registros, $motivo): void {
            $this->bloquearAula($aula);
            $sesion = AulaSesionClase::query()->where('aula_virtual_id', $aula->id)->lockForUpdate()->findOrFail($sesion->id);
            if ($sesion->estado === 'cancelada') {
                throw ValidationException::withMessages(['sesion' => 'No se puede registrar una sesión cancelada.']);
            }
            foreach ($registros as $asistenciaId => $datos) {
                $asistencia = AulaAsistencia::query()->where('aula_sesion_clase_id', $sesion->id)->lockForUpdate()->findOrFail($asistenciaId);
                $estado = $datos['estado'] ?? 'pendiente';
                if (! in_array($estado, ['pendiente', 'presente', 'ausente', 'tardanza', 'ausente_justificada'], true)) {
                    throw ValidationException::withMessages(['asistencias' => 'Se recibió un estado de asistencia no válido.']);
                }
                $observaciones = filled($datos['observaciones'] ?? null) ? trim($datos['observaciones']) : null;
                if ($estado === 'ausente_justificada' && ! $observaciones) {
                    throw ValidationException::withMessages(['asistencias' => 'Una ausencia justificada requiere una observación.']);
                }
                if ($asistencia->estado !== $estado || $asistencia->observaciones !== $observaciones) {
                    AulaHistorialAsistencia::query()->create([
                        'aula_asistencia_id' => $asistencia->id,
                        'estado_anterior' => $asistencia->estado,
                        'estado_nuevo' => $estado,
                        'observaciones_anteriores' => $asistencia->observaciones,
                        'observaciones_nuevas' => $observaciones,
                        'motivo' => $motivo,
                        'cambiado_por' => $actor->id,
                        'cambiado_at' => now(),
                    ]);
                }
                $asistencia->update([
                    'estado' => $estado,
                    'observaciones' => $observaciones,
                    'registrado_por' => $estado === 'pendiente' ? null : $actor->id,
                    'registrado_at' => $estado === 'pendiente' ? null : now(),
                ]);
            }
            $pendientes = $sesion->asistencias()->where('estado', 'pendiente')->exists();
            $sesion->update([
                'estado' => $pendientes ? 'programada' : 'registrada',
                'registrada_por' => $pendientes ? null : $actor->id,
                'registrada_at' => $pendientes ? null : now(),
            ]);
        }, 3);
    }

    public function cancelar(AulaVirtual $aula, AulaSesionClase $sesion, User $actor, string $motivo): void
    {
        DB::transaction(function () use ($aula, $sesion, $actor, $motivo): void {
            $this->bloquearAula($aula);
            $sesion = AulaSesionClase::query()->where('aula_virtual_id', $aula->id)->lockForUpdate()->findOrFail($sesion->id);
            $sesion->update(['estado' => 'cancelada', 'cancelada_por' => $actor->id, 'cancelada_at' => now(), 'motivo_cancelacion' => $motivo]);
        }, 3);
    }

    public function resumen(Collection $asistencias): array
    {
        $validas = $asistencias->where('sesionClase.estado', 'registrada');
        $presentes = $validas->whereIn('estado', ['presente', 'tardanza'])->count();

        return [
            'sesiones' => $validas->count(),
            'presentes' => $presentes,
            'ausencias' => $validas->whereIn('estado', ['ausente', 'ausente_justificada'])->count(),
            'porcentaje' => $validas->isEmpty() ? null : round($presentes / $validas->count() * 100, 1),
        ];
    }

    private function generarListado(AulaVirtual $aula, AulaSesionClase $sesion): void
    {
        foreach ($this->matriculasEnFecha($aula, $sesion->inicio_at) as $matricula) {
            AulaAsistencia::query()->firstOrCreate(
                ['aula_sesion_clase_id' => $sesion->id, 'matricula_id' => $matricula->id],
                ['estado' => 'pendiente']
            );
        }
        $sesion->update(['listado_generado_at' => now()]);
    }

    private function matriculasEnFecha(AulaVirtual $aula, CarbonInterface $fecha): Collection
    {
        return Matricula::query()
            ->withTrashed()
            ->whereNotNull('aprobada_at')
            ->where('aprobada_at', '<=', $fecha)
            ->where(function ($query) use ($aula): void {
                $query->where('grupo_id', $aula->grupo_id)
                    ->orWhereHas('historialCambiosGrupo', fn ($historial) => $historial->where('grupo_anterior_id', $aula->grupo_id)->orWhere('grupo_nuevo_id', $aula->grupo_id));
            })
            ->with(['historialCambiosGrupo' => fn ($query) => $query->orderByDesc('cambiado_at'), 'historialEstados' => fn ($query) => $query->orderByDesc('cambiado_at')])
            ->get()
            ->filter(function (Matricula $matricula) use ($aula, $fecha): bool {
                $grupo = $matricula->grupo_id;
                foreach ($matricula->historialCambiosGrupo->where('cambiado_at', '>', $fecha) as $cambio) {
                    $grupo = $cambio->grupo_anterior_id;
                }
                $estado = $matricula->estado;
                foreach ($matricula->historialEstados->where('cambiado_at', '>', $fecha) as $cambio) {
                    $estado = $cambio->estado_anterior;
                }

                return (int) $grupo === (int) $aula->grupo_id && $estado === 'activa';
            })
            ->values();
    }

    private function bloquearAula(AulaVirtual $aula): void
    {
        $estado = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id)->estado;
        if ($estado !== 'activa') {
            throw ValidationException::withMessages(['aula' => 'La asistencia solo puede registrarse en aulas activas.']);
        }
    }
}
