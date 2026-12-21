<?php

namespace App\Services\Campus\Foros;

use App\Models\AulaContenido;
use App\Models\AulaForo;
use App\Models\AulaForoHistorialParticipacion;
use App\Models\AulaForoParticipacion;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionarForosCampusService
{
    public function guardar(AulaVirtual $aula, AulaSeccion $seccion, User $actor, array $datos, ?AulaForo $foro = null): AulaForo
    {
        return DB::transaction(function () use ($aula, $seccion, $actor, $datos, $foro): AulaForo {
            $this->bloquearAulaEditable($aula);
            abort_unless((int) $seccion->aula_virtual_id === (int) $aula->id, 404);
            if ($foro) {
                $foro = $this->bloquearForo($aula, $foro);
                $contenido = $foro->contenido;
                $contenido->aula_seccion_id = $seccion->id;
            } else {
                $orden = ((int) AulaContenido::query()->where('aula_seccion_id', $seccion->id)->lockForUpdate()->max('orden')) + 1;
                $contenido = new AulaContenido(['tipo' => 'foro', 'orden' => $orden, 'estado' => 'borrador', 'creado_por' => $actor->id]);
                $contenido->aula_seccion_id = $seccion->id;
            }
            $contenido->fill(['titulo' => $datos['titulo'], 'descripcion' => $this->textoSeguro($datos['descripcion'] ?? null)])->save();
            $foro ??= new AulaForo(['aula_contenido_id' => $contenido->id]);
            $foro->fill(['disponible_desde' => $datos['disponible_desde'] ?? null, 'cierre_at' => $datos['cierre_at'] ?? null])->save();

            return $foro->fresh('contenido.seccion');
        }, 3);
    }

    public function cambiarEstado(AulaVirtual $aula, AulaForo $foro, string $estado): void
    {
        DB::transaction(function () use ($aula, $foro, $estado): void {
            $this->bloquearAulaEditable($aula);
            $foro = $this->bloquearForo($aula, $foro);
            $foro->contenido->update(['estado' => $estado, 'publicado_at' => $estado === 'publicado' ? now() : null]);
        }, 3);
    }

    public function participar(AulaVirtual $aula, AulaForo $foro, User $actor, ?Matricula $matricula, string $contenido, ?AulaForoParticipacion $padre = null): AulaForoParticipacion
    {
        return DB::transaction(function () use ($aula, $foro, $actor, $matricula, $contenido, $padre): AulaForoParticipacion {
            $foro = $this->bloquearForo($aula, $foro);
            if ($aula->estado !== 'activa' || $foro->contenido->estado !== 'publicado' || ($foro->disponible_desde && now()->lt($foro->disponible_desde)) || ($foro->cierre_at && now()->gte($foro->cierre_at))) {
                throw ValidationException::withMessages(['foro' => 'El foro no admite participaciones en este momento.']);
            }
            if ($matricula) {
                abort_unless((int) $matricula->grupo_id === (int) $aula->grupo_id && in_array($matricula->estado, ['activa', 'finalizada'], true), 403);
            }
            if ($padre) {
                abort_unless((int) $padre->aula_foro_id === (int) $foro->id && $padre->participacion_padre_id === null, 422);
            }

            return AulaForoParticipacion::query()->create([
                'aula_foro_id' => $foro->id,
                'autor_id' => $actor->id,
                'matricula_id' => $matricula?->id,
                'participacion_padre_id' => $padre?->id,
                'contenido' => $this->textoSeguro($contenido, true),
                'estado' => 'visible',
            ]);
        }, 3);
    }

    public function editar(AulaVirtual $aula, AulaForoParticipacion $participacion, User $actor, string $contenido): void
    {
        DB::transaction(function () use ($aula, $participacion, $actor, $contenido): void {
            $participacion = AulaForoParticipacion::query()->with('foro.contenido.seccion')->lockForUpdate()->findOrFail($participacion->id);
            abort_unless((int) $participacion->foro->contenido->seccion->aula_virtual_id === (int) $aula->id, 404);
            abort_unless((int) $participacion->autor_id === (int) $actor->id && $participacion->estado === 'visible', 403);
            if ($aula->estado !== 'activa' || ($participacion->foro->cierre_at && now()->gte($participacion->foro->cierre_at))) {
                throw ValidationException::withMessages(['foro' => 'El foro ya cerró.']);
            }
            $nuevo = $this->textoSeguro($contenido, true);
            $this->historial($participacion, 'edicion', $actor, $nuevo, 'visible', null);
            $participacion->update(['contenido' => $nuevo, 'editada_at' => now()]);
        }, 3);
    }

    public function retirar(AulaVirtual $aula, AulaForoParticipacion $participacion, User $actor): void
    {
        DB::transaction(function () use ($aula, $participacion, $actor): void {
            $participacion = AulaForoParticipacion::query()->with('foro.contenido.seccion')->lockForUpdate()->findOrFail($participacion->id);
            abort_unless((int) $participacion->foro->contenido->seccion->aula_virtual_id === (int) $aula->id && (int) $participacion->autor_id === (int) $actor->id, 403);
            $this->historial($participacion, 'retiro', $actor, $participacion->contenido, 'retirada', null);
            $participacion->update(['estado' => 'retirada']);
        }, 3);
    }

    public function moderar(AulaVirtual $aula, AulaForoParticipacion $participacion, User $actor, string $estado, string $motivo): void
    {
        DB::transaction(function () use ($aula, $participacion, $actor, $estado, $motivo): void {
            $this->bloquearAulaEditable($aula);
            $participacion = AulaForoParticipacion::query()->whereHas('foro.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->lockForUpdate()->findOrFail($participacion->id);
            $accion = $estado === 'oculta' ? 'ocultacion' : 'restauracion';
            $this->historial($participacion, $accion, $actor, $participacion->contenido, $estado, $motivo);
            $participacion->update(['estado' => $estado]);
        }, 3);
    }

    private function historial(AulaForoParticipacion $participacion, string $accion, User $actor, string $contenido, string $estado, ?string $motivo): void
    {
        AulaForoHistorialParticipacion::query()->create([
            'aula_foro_participacion_id' => $participacion->id,
            'accion' => $accion,
            'contenido_anterior' => $participacion->contenido,
            'contenido_nuevo' => $contenido,
            'estado_anterior' => $participacion->estado,
            'estado_nuevo' => $estado,
            'motivo' => $motivo,
            'cambiado_por' => $actor->id,
            'cambiado_at' => now(),
        ]);
    }

    private function textoSeguro(?string $texto, bool $requerido = false): ?string
    {
        $limpio = trim(strip_tags((string) $texto));
        if ($requerido && $limpio === '') {
            throw ValidationException::withMessages(['contenido' => 'Escribe un mensaje para participar.']);
        }

        return $limpio === '' ? null : $limpio;
    }

    private function bloquearForo(AulaVirtual $aula, AulaForo $foro): AulaForo
    {
        return AulaForo::query()->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->with('contenido.seccion')->lockForUpdate()->findOrFail($foro->id);
    }

    private function bloquearAulaEditable(AulaVirtual $aula): void
    {
        $estado = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id)->estado;
        if (! in_array($estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages(['aula' => 'El aula ya no permite modificar foros.']);
        }
    }
}
