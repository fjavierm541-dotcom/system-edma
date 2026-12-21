<?php

namespace App\Services\Campus\Calificaciones;

use App\Models\AulaActividad;
use App\Models\AulaBloqueCalificacion;
use App\Models\AulaCalificacion;
use App\Models\AulaContenido;
use App\Models\AulaHistorialCalificacion;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionarCalificacionesCampusService
{
    public function guardarBloque(
        AulaVirtual $aula,
        array $datos,
        ?AulaBloqueCalificacion $bloque = null
    ): AulaBloqueCalificacion {
        return DB::transaction(function () use ($aula, $datos, $bloque): AulaBloqueCalificacion {
            $this->bloquearAulaEditable($aula);
            $bloqueGuardado = $bloque
                ? AulaBloqueCalificacion::query()->where('aula_virtual_id', $aula->id)->lockForUpdate()->findOrFail($bloque->id)
                : new AulaBloqueCalificacion([
                    'aula_virtual_id' => $aula->id,
                    'orden' => ((int) AulaBloqueCalificacion::query()->where('aula_virtual_id', $aula->id)->max('orden')) + 1,
                ]);

            $bloqueGuardado->fill([
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
            ])->save();

            return $bloqueGuardado->fresh();
        }, 3);
    }

    public function guardarActividad(
        AulaVirtual $aula,
        AulaSeccion $seccion,
        User $usuario,
        array $datos,
        ?AulaActividad $actividad = null
    ): AulaActividad {
        return DB::transaction(function () use ($aula, $seccion, $usuario, $datos, $actividad): AulaActividad {
            $this->bloquearAulaEditable($aula);
            $seccionBloqueada = AulaSeccion::query()
                ->where('aula_virtual_id', $aula->id)
                ->lockForUpdate()
                ->findOrFail($seccion->id);

            if (! empty($datos['aula_bloque_calificacion_id'])) {
                AulaBloqueCalificacion::query()
                    ->where('aula_virtual_id', $aula->id)
                    ->findOrFail($datos['aula_bloque_calificacion_id']);
            }

            if ($actividad) {
                $actividadBloqueada = AulaActividad::query()
                    ->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                    ->lockForUpdate()
                    ->findOrFail($actividad->id);
                $contenido = $actividadBloqueada->contenido()->lockForUpdate()->firstOrFail();

                if ($actividadBloqueada->calificaciones()->exists()
                    && bccomp((string) $actividadBloqueada->puntos_maximos, (string) $datos['puntos_maximos'], 2) !== 0) {
                    throw ValidationException::withMessages([
                        'puntos_maximos' => 'Los puntos máximos no pueden cambiar después de registrar calificaciones.',
                    ]);
                }
            } else {
                $orden = ((int) AulaContenido::query()->where('aula_seccion_id', $seccionBloqueada->id)->max('orden')) + 1;
                $contenido = AulaContenido::query()->create([
                    'aula_seccion_id' => $seccionBloqueada->id,
                    'tipo' => 'actividad_manual',
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'] ?? null,
                    'orden' => $orden,
                    'estado' => 'borrador',
                    'creado_por' => $usuario->id,
                ]);
                $actividadBloqueada = new AulaActividad(['aula_contenido_id' => $contenido->id]);
            }

            $contenido->update([
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
            ]);
            $actividadBloqueada->fill([
                'aula_bloque_calificacion_id' => $datos['aula_bloque_calificacion_id'] ?? null,
                'categoria' => $datos['categoria'],
                'categoria_otro' => $datos['categoria'] === 'otros' ? $datos['categoria_otro'] : null,
                'puntos_maximos' => $datos['puntos_maximos'],
                'fecha_actividad' => $datos['fecha_actividad'] ?? null,
            ])->save();

            return $actividadBloqueada->fresh(['contenido']);
        }, 3);
    }

    public function cambiarEstadoActividad(AulaVirtual $aula, AulaActividad $actividad, string $estado): void
    {
        DB::transaction(function () use ($aula, $actividad, $estado): void {
            $this->bloquearAulaEditable($aula);
            $actividadBloqueada = AulaActividad::query()
                ->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->lockForUpdate()
                ->findOrFail($actividad->id);
            abort_unless($actividadBloqueada->contenido?->tipo === 'actividad_manual', 404);
            $actividadBloqueada->contenido()->update([
                'estado' => $estado,
                'publicado_at' => $estado === 'publicado' ? now() : null,
            ]);
        }, 3);
    }

    public function guardarCalificacion(
        AulaVirtual $aula,
        AulaActividad $actividad,
        Matricula $matricula,
        User $usuario,
        array $datos
    ): AulaCalificacion {
        return DB::transaction(function () use ($aula, $actividad, $matricula, $usuario, $datos): AulaCalificacion {
            $this->bloquearAulaCalificable($aula);
            $actividadBloqueada = AulaActividad::query()
                ->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->lockForUpdate()
                ->findOrFail($actividad->id);
            $matriculaBloqueada = Matricula::withTrashed()
                ->where('grupo_id', $aula->grupo_id)
                ->lockForUpdate()
                ->findOrFail($matricula->id);

            if ($actividadBloqueada->puntos_maximos === null) {
                throw ValidationException::withMessages(['calificacion' => 'Esta actividad no es calificable.']);
            }

            $calificacion = AulaCalificacion::query()->lockForUpdate()->firstOrNew([
                'aula_actividad_id' => $actividadBloqueada->id,
                'matricula_id' => $matriculaBloqueada->id,
            ]);
            $anterior = $calificacion->exists ? $calificacion->getAttributes() : [];

            if ($calificacion->publicada_at && blank($datos['motivo'] ?? null)) {
                throw ValidationException::withMessages([
                    'motivo' => 'Explica el motivo de la corrección de una calificación publicada.',
                ]);
            }

            $esAjusteDerivado = $calificacion->exists
                && in_array($calificacion->origen_puntuacion, ['tarea', 'evaluacion'], true);
            if ($esAjusteDerivado && blank($datos['motivo'] ?? null)) {
                throw ValidationException::withMessages([
                    'motivo' => 'Explica el motivo del ajuste manual sobre una calificación consolidada.',
                ]);
            }

            $estado = $datos['estado'];
            $puntos = $estado === 'calificada' ? $datos['puntos_obtenidos'] : ($estado === 'no_entregada' ? ($datos['puntos_obtenidos'] ?? null) : null);
            if ($puntos !== null && bccomp((string) $puntos, (string) $actividadBloqueada->puntos_maximos, 2) === 1) {
                throw ValidationException::withMessages(['puntos_obtenidos' => 'La puntuación supera el máximo de la actividad.']);
            }

            $calificacion->fill([
                'puntos_obtenidos' => $puntos,
                'estado' => $estado,
                'origen_puntuacion' => $esAjusteDerivado ? 'ajuste_manual' : 'manual',
                'retroalimentacion' => $datos['retroalimentacion'] ?? null,
                'calificada_por' => $usuario->id,
                'calificada_at' => now(),
            ])->save();

            $this->registrarHistorial(
                $calificacion,
                $anterior,
                $calificacion->exists && $anterior !== [] ? 'correccion' : 'registro',
                $datos['motivo'] ?? null,
                $usuario
            );

            return $calificacion->fresh();
        }, 3);
    }

    public function cambiarPublicacion(
        AulaVirtual $aula,
        AulaCalificacion $calificacion,
        bool $publicar,
        User $usuario
    ): void {
        DB::transaction(function () use ($aula, $calificacion, $publicar, $usuario): void {
            $this->bloquearAulaCalificable($aula);
            $calificacionBloqueada = AulaCalificacion::query()
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->lockForUpdate()
                ->findOrFail($calificacion->id);
            $anterior = $calificacionBloqueada->getAttributes();
            if ($publicar && $calificacionBloqueada->estado === 'pendiente') {
                throw ValidationException::withMessages([
                    'calificacion' => 'Completa la calificación antes de publicarla.',
                ]);
            }
            $momento = $publicar ? now() : null;

            $calificacionBloqueada->update([
                'publicada_por' => $publicar ? $usuario->id : null,
                'publicada_at' => $momento,
                'primera_publicacion_at' => $calificacionBloqueada->primera_publicacion_at ?? $momento,
            ]);

            $this->registrarHistorial(
                $calificacionBloqueada,
                $anterior,
                $publicar ? 'publicacion' : 'retiro_publicacion',
                null,
                $usuario
            );
        }, 3);
    }

    private function registrarHistorial(
        AulaCalificacion $calificacion,
        array $anterior,
        string $tipo,
        ?string $motivo,
        User $usuario
    ): void {
        AulaHistorialCalificacion::query()->create([
            'aula_calificacion_id' => $calificacion->id,
            'tipo_cambio' => $tipo,
            'puntos_anteriores' => $anterior['puntos_obtenidos'] ?? null,
            'puntos_nuevos' => $calificacion->puntos_obtenidos,
            'estado_anterior' => $anterior['estado'] ?? null,
            'estado_nuevo' => $calificacion->estado,
            'origen_anterior' => $anterior['origen_puntuacion'] ?? null,
            'origen_nuevo' => $calificacion->origen_puntuacion,
            'retroalimentacion_anterior' => $anterior['retroalimentacion'] ?? null,
            'retroalimentacion_nueva' => $calificacion->retroalimentacion,
            'publicada_anterior_at' => $anterior['publicada_at'] ?? null,
            'publicada_nueva_at' => $calificacion->publicada_at,
            'motivo' => $motivo,
            'cambiado_por' => $usuario->id,
            'cambiado_at' => now(),
        ]);
    }

    private function bloquearAulaEditable(AulaVirtual $aula): AulaVirtual
    {
        $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
        if (! in_array($aulaBloqueada->estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages(['aula' => 'El aula ya no permite modificar actividades.']);
        }

        return $aulaBloqueada;
    }

    private function bloquearAulaCalificable(AulaVirtual $aula): AulaVirtual
    {
        $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
        if (! in_array($aulaBloqueada->estado, ['preparacion', 'activa', 'cerrada'], true)) {
            throw ValidationException::withMessages(['aula' => 'El aula archivada no permite modificar calificaciones.']);
        }

        return $aulaBloqueada;
    }
}
