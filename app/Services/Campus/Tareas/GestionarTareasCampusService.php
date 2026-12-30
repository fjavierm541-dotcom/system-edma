<?php

namespace App\Services\Campus\Tareas;

use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;

use App\Models\AulaActividad;
use App\Models\AulaCalificacion;
use App\Models\AulaContenido;
use App\Models\AulaHistorialCalificacion;
use App\Models\AulaSeccion;
use App\Models\AulaTarea;
use App\Models\AulaTareaEntrega;
use App\Models\AulaTareaEntregaVersion;
use App\Models\AulaTareaHistorialPuntuacion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarTareasCampusService
{
    public function __construct(
        private readonly GestionarArchivoPrivadoCampusService $archivos
    ) {}

    public function guardarTarea(
        AulaVirtual $aula,
        AulaSeccion $seccion,
        User $usuario,
        array $datos,
        ?AulaTarea $tarea = null
    ): AulaTarea {
        return DB::transaction(function () use ($aula, $seccion, $usuario, $datos, $tarea): AulaTarea {
            $this->bloquearAulaEditable($aula);
            $seccionBloqueada = AulaSeccion::query()
                ->where('aula_virtual_id', $aula->id)
                ->lockForUpdate()
                ->findOrFail($seccion->id);

            if (! empty($datos['aula_bloque_calificacion_id'])) {
                abort_unless(
                    DB::table('aula_bloques_calificacion')
                        ->where('aula_virtual_id', $aula->id)
                        ->where('id', $datos['aula_bloque_calificacion_id'])
                        ->exists(),
                    404
                );
            }

            if ($tarea) {
                $tareaBloqueada = AulaTarea::query()
                    ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                    ->lockForUpdate()
                    ->findOrFail($tarea->id);
                $actividad = $tareaBloqueada->actividad()->lockForUpdate()->firstOrFail();
                $contenido = $actividad->contenido()->lockForUpdate()->firstOrFail();

                if ($tareaBloqueada->entregas()->whereHas('versiones', fn ($query) => $query->where('estado', 'enviada'))->exists()) {
                    $puntosActuales = $actividad->puntos_maximos;
                    $puntosNuevos = $datos['puntos_maximos'] ?? null;
                    $cambiaronPuntos = ($puntosActuales === null) !== ($puntosNuevos === null)
                        || ($puntosActuales !== null && bccomp((string) $puntosActuales, (string) $puntosNuevos, 2) !== 0);
                    $cambiosEstructurales =
                        $cambiaronPuntos
                        || $tareaBloqueada->intentos_maximos !== ($datos['intentos_maximos'] ?? null)
                        || $tareaBloqueada->metodo_calificacion_intentos !== $datos['metodo_calificacion_intentos']
                        || $tareaBloqueada->modalidades()->pluck('modalidad')->sort()->values()->all()
                            !== collect($datos['modalidades'])->sort()->values()->all();
                    if ($cambiosEstructurales) {
                        throw ValidationException::withMessages([
                            'tarea' => 'No se pueden cambiar puntos, intentos, método o modalidades después de recibir entregas.',
                        ]);
                    }
                }
            } else {
                $contenido = AulaContenido::query()->create([
                    'aula_seccion_id' => $seccionBloqueada->id,
                    'tipo' => 'tarea',
                    'titulo' => $datos['titulo'],
                    'descripcion' => $datos['descripcion'],
                    'orden' => ((int) AulaContenido::query()->where('aula_seccion_id', $seccionBloqueada->id)->max('orden')) + 1,
                    'estado' => 'borrador',
                    'creado_por' => $usuario->id,
                ]);
                $actividad = AulaActividad::query()->create([
                    'aula_contenido_id' => $contenido->id,
                    'categoria' => 'tarea',
                    'puntos_maximos' => $datos['puntos_maximos'] ?? null,
                    'aula_bloque_calificacion_id' => $datos['puntos_maximos'] ?? null
                        ? ($datos['aula_bloque_calificacion_id'] ?? null)
                        : null,
                ]);
                $tareaBloqueada = new AulaTarea(['aula_actividad_id' => $actividad->id]);
            }

            $contenido->update(['titulo' => $datos['titulo'], 'descripcion' => $datos['descripcion']]);
            $actividad->update([
                'puntos_maximos' => $datos['puntos_maximos'] ?? null,
                'aula_bloque_calificacion_id' => filled($datos['puntos_maximos'] ?? null)
                    ? ($datos['aula_bloque_calificacion_id'] ?? null)
                    : null,
            ]);
            $tareaBloqueada->fill([
                'disponible_desde' => $datos['disponible_desde'] ?? null,
                'fecha_limite' => $datos['fecha_limite'] ?? null,
                'cierre_entregas' => $datos['cierre_entregas'] ?? null,
                'permite_tardias' => (bool) ($datos['permite_tardias'] ?? false),
                'permite_reenvio' => (bool) ($datos['permite_reenvio'] ?? false),
                'intentos_maximos' => $datos['intentos_maximos'] ?? null,
                'metodo_calificacion_intentos' => $datos['metodo_calificacion_intentos'],
            ])->save();

            $tareaBloqueada->modalidades()->delete();
            $tareaBloqueada->modalidades()->createMany(
                collect($datos['modalidades'])->unique()->map(fn ($modalidad) => ['modalidad' => $modalidad])->all()
            );

            return $tareaBloqueada->fresh(['actividad.contenido', 'modalidades']);
        }, 3);
    }

    public function cambiarEstado(AulaVirtual $aula, AulaTarea $tarea, string $estado): void
    {
        DB::transaction(function () use ($aula, $tarea, $estado): void {
            $this->bloquearAulaEditable($aula);
            $tareaBloqueada = $this->bloquearTarea($aula, $tarea);
            if ($estado === 'publicado' && ! $tareaBloqueada->modalidades()->exists()) {
                throw ValidationException::withMessages(['tarea' => 'Agrega al menos una modalidad antes de publicar.']);
            }
            $tareaBloqueada->actividad->contenido()->update([
                'estado' => $estado,
                'publicado_at' => $estado === 'publicado' ? now() : null,
            ]);
        }, 3);
    }

    public function guardarEntrega(
        AulaVirtual $aula,
        AulaTarea $tarea,
        Matricula $matricula,
        User $usuario,
        array $datos,
        ?UploadedFile $archivo
    ): AulaTareaEntregaVersion {
        $archivoNuevo = null;
        if ($archivo) {
            $tipo = $datos['tipo_archivo'] ?? 'documento';
            $archivoNuevo = $this->archivos->guardar($archivo, $tipo, $aula, $usuario, 'entregas');
        }

        try {
            return DB::transaction(function () use ($aula, $tarea, $matricula, $datos, $archivoNuevo): AulaTareaEntregaVersion {
                $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
                if ($aulaBloqueada->estado !== 'activa') {
                    throw ValidationException::withMessages(['entrega' => 'El aula no admite nuevas entregas.']);
                }
                $tareaBloqueada = $this->bloquearTarea($aulaBloqueada, $tarea);
                $tareaBloqueada->loadMissing(['actividad.contenido.seccion', 'modalidades']);
                $contenido = $tareaBloqueada->actividad->contenido;
                if ($contenido->estado !== 'publicado' || $contenido->seccion->estado !== 'publicada') {
                    throw ValidationException::withMessages(['entrega' => 'La tarea no está disponible.']);
                }

                $matriculaBloqueada = Matricula::query()
                    ->where('grupo_id', $aula->grupo_id)
                    ->whereIn('estado', ['activa', 'finalizada'])
                    ->lockForUpdate()
                    ->findOrFail($matricula->id);
                $ahora = now();

                $entrega = AulaTareaEntrega::query()->firstOrCreate([
                    'aula_tarea_id' => $tareaBloqueada->id,
                    'matricula_id' => $matriculaBloqueada->id,
                ]);
                $entrega = AulaTareaEntrega::query()->lockForUpdate()->findOrFail($entrega->id);
                $condiciones = CondicionesIndividualesCampusService::tarea($tareaBloqueada, $entrega->excepciones()->whereNull('revocado_at')->get(), $aulaBloqueada);
                $entrega->load('versiones');
                $impedimento = DisponibilidadEntrega::impedimento($aulaBloqueada, $tareaBloqueada, $entrega, $condiciones);
                if ($impedimento !== null) {
                    throw ValidationException::withMessages(['entrega' => $impedimento]);
                }
                $limite = $condiciones['limite'];
                $version = $entrega->versiones()->where('estado', 'borrador')->lockForUpdate()->first();
                if (isset($datos['borrador_id']) && (int) $datos['borrador_id'] !== (int) $version?->id) {
                    throw ValidationException::withMessages(['entrega' => 'El intento cambió. Vuelve a abrir la tarea antes de continuar.']);
                }
                if (! $version) {
                    $version = $entrega->versiones()->create([
                        'numero_intento' => ((int) $entrega->versiones()->max('numero_intento')) + 1,
                        'estado' => 'borrador',
                    ]);
                }

                $modalidades = $tareaBloqueada->modalidades->pluck('modalidad');
                if (filled($datos['contenido_texto'] ?? null) && ! $modalidades->contains('texto')) {
                    throw ValidationException::withMessages(['contenido_texto' => 'La tarea no admite entregas de texto.']);
                }
                if (filled($datos['url_externa'] ?? null) && ! $modalidades->contains('enlace')) {
                    throw ValidationException::withMessages(['url_externa' => 'La tarea no admite entregas por enlace.']);
                }
                if ($archivoNuevo && ! $modalidades->contains($datos['tipo_archivo'])) {
                    throw ValidationException::withMessages(['archivo' => 'Este tipo de archivo no está habilitado para la tarea.']);
                }

                if (array_key_exists('contenido_texto', $datos) && $modalidades->contains('texto')) {
                    $version->update(['contenido_texto' => $datos['contenido_texto']]);
                }
                foreach ($datos['enlaces'] ?? [] as $id => $url) {
                    if (! $modalidades->contains('enlace') || ! ctype_digit((string) $id)) {
                        throw ValidationException::withMessages(['enlaces' => 'Enlace no permitido.']);
                    }
                    $version->enlaces()->findOrFail($id)->update(['url_externa' => $url]);
                }
                if (filled($datos['url_externa'] ?? null)) {
                    $version->enlaces()->firstOrCreate(
                        ['url_externa' => $datos['url_externa']],
                        ['orden' => ((int) $version->enlaces()->max('orden')) + 1]
                    );
                }
                if (filled($datos['reemplazar'] ?? null)) {
                    if (! $archivoNuevo) {
                        throw ValidationException::withMessages(['archivo' => 'Selecciona el archivo de reemplazo.']);
                    }
                    $vinculo = $version->archivos()->lockForUpdate()->findOrFail($datos['reemplazar']);
                    $anterior = $vinculo->archivo;
                    $vinculo->update(['archivo_id' => $archivoNuevo->id]);
                    DB::afterCommit(fn () => $this->archivos->eliminarSiHuerfano($anterior));
                } elseif ($archivoNuevo) {
                    $version->archivos()->create([
                        'archivo_id' => $archivoNuevo->id,
                        'orden' => ((int) $version->archivos()->max('orden')) + 1,
                    ]);
                }

                if ((bool) ($datos['enviar'] ?? false)) {
                    $tieneEvidencia = filled($version->fresh()->contenido_texto)
                        || $version->enlaces()->exists()
                        || $version->archivos()->exists();
                    if (! $tieneEvidencia) {
                        throw ValidationException::withMessages(['entrega' => 'Agrega al menos una evidencia antes de enviar.']);
                    }
                    $version->update([
                        'estado' => 'enviada',
                        'enviada_at' => $ahora,
                        'fecha_limite_aplicada' => $limite,
                    ]);
                }

                return $version->fresh(['archivos.archivo', 'enlaces']);
            }, 3);
        } catch (Throwable $exception) {
            if ($archivoNuevo) {
                $this->archivos->eliminarSiHuerfano($archivoNuevo);
            }
            throw $exception;
        }
    }

    public function calificar(
        AulaVirtual $aula,
        AulaTareaEntregaVersion $version,
        User $usuario,
        array $datos
    ): void {
        DB::transaction(function () use ($aula, $version, $usuario, $datos): void {
            $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
            if (! in_array($aulaBloqueada->estado, ['activa', 'cerrada'], true)) {
                throw ValidationException::withMessages(['aula' => 'El aula no permite revisar entregas.']);
            }
            $versionBloqueada = AulaTareaEntregaVersion::query()
                ->whereHas('entrega.tarea.actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->lockForUpdate()
                ->findOrFail($version->id);
            abort_unless($versionBloqueada->estado === 'enviada', 422);
            $tarea = $versionBloqueada->entrega->tarea;
            $actividad = $tarea->actividad;
            $puntos = $actividad->puntos_maximos === null ? null : ($datos['puntos_obtenidos'] ?? null);
            if ($puntos !== null && bccomp((string) $puntos, (string) $actividad->puntos_maximos, 2) === 1) {
                throw ValidationException::withMessages(['puntos_obtenidos' => 'La puntuación supera el máximo de la tarea.']);
            }

            if (($versionBloqueada->calificada_at || $versionBloqueada->retroalimentacion !== null) && blank($datos['motivo'] ?? null)) {
                throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la corrección.']);
            }
            AulaTareaHistorialPuntuacion::query()->create([
                'aula_tarea_entrega_version_id' => $versionBloqueada->id,
                'puntos_anteriores' => $versionBloqueada->puntos_obtenidos,
                'puntos_nuevos' => $puntos,
                'retroalimentacion_anterior' => $versionBloqueada->retroalimentacion,
                'retroalimentacion_nueva' => $datos['retroalimentacion'] ?? null,
                'motivo' => $datos['motivo'] ?? 'Revisión inicial de la entrega',
                'cambiado_por' => $usuario->id,
                'cambiado_at' => now(),
            ]);
            $versionBloqueada->update([
                'puntos_obtenidos' => $puntos,
                'retroalimentacion' => $datos['retroalimentacion'] ?? null,
                'calificada_por' => $usuario->id,
                'calificada_at' => now(),
            ]);

            if ($actividad->puntos_maximos !== null) {
                $this->consolidarCalificacion($actividad, $versionBloqueada->entrega, $usuario);
            }
        }, 3);
    }

    public function devolver(AulaVirtual $aula, AulaTareaEntregaVersion $version, User $usuario, string $motivo): void
    {
        DB::transaction(function () use ($aula, $version, $usuario, $motivo): void {
            $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
            if (! in_array($aulaBloqueada->estado, ['activa', 'cerrada'], true)) {
                throw ValidationException::withMessages(['aula' => 'El aula no permite devolver entregas.']);
            }
            $versionBloqueada = AulaTareaEntregaVersion::query()
                ->whereHas('entrega.tarea.actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
                ->lockForUpdate()
                ->findOrFail($version->id);
            abort_unless($versionBloqueada->estado === 'enviada', 422);
            $entrega = $versionBloqueada->entrega;
            $tarea = $entrega->tarea;
            $usados = $entrega->versiones()->where('estado', 'enviada')->count();
            $extra = (int) ($entrega->excepciones()->whereNull('revocado_at')->sum('intentos_adicionales'));
            if ($tarea->intentos_maximos !== null && $usados >= $tarea->intentos_maximos + $extra) {
                throw ValidationException::withMessages(['entrega' => 'Autoriza un intento adicional antes de devolver esta entrega.']);
            }
            $versionBloqueada->update([
                'devuelta_por' => $usuario->id,
                'devuelta_at' => now(),
                'motivo_devolucion' => $motivo,
            ]);
            $entrega->versiones()->firstOrCreate(
                ['estado' => 'borrador'],
                ['numero_intento' => ((int) $entrega->versiones()->max('numero_intento')) + 1]
            );
        }, 3);
    }

    private function consolidarCalificacion(AulaActividad $actividad, AulaTareaEntrega $entrega, User $usuario): void
    {
        $versiones = $entrega->versiones()->where('estado', 'enviada')->whereNotNull('puntos_obtenidos')->orderBy('numero_intento')->get();
        if ($versiones->isEmpty()) {
            return;
        }
        $puntos = match ($entrega->tarea->metodo_calificacion_intentos) {
            'primero' => $versiones->first()->puntos_obtenidos,
            'ultimo' => $versiones->last()->puntos_obtenidos,
            'promedio' => $versiones->avg(fn ($version) => (float) $version->puntos_obtenidos),
            default => $versiones->max(fn ($version) => (float) $version->puntos_obtenidos),
        };
        $calificacion = AulaCalificacion::query()->lockForUpdate()->firstOrNew([
            'aula_actividad_id' => $actividad->id,
            'matricula_id' => $entrega->matricula_id,
        ]);
        if ($calificacion->exists && $calificacion->origen_puntuacion === 'ajuste_manual') {
            return;
        }
        $anterior = $calificacion->getAttributes();
        $calificacion->fill([
            'puntos_obtenidos' => $puntos,
            'estado' => 'calificada',
            'origen_puntuacion' => 'tarea',
            'calificada_por' => $usuario->id,
            'calificada_at' => now(),
        ])->save();
        AulaHistorialCalificacion::query()->create([
            'aula_calificacion_id' => $calificacion->id,
            'tipo_cambio' => $anterior === [] ? 'registro' : 'recalculo',
            'puntos_anteriores' => $anterior['puntos_obtenidos'] ?? null,
            'puntos_nuevos' => $calificacion->puntos_obtenidos,
            'estado_anterior' => $anterior['estado'] ?? null,
            'estado_nuevo' => 'calificada',
            'origen_anterior' => $anterior['origen_puntuacion'] ?? null,
            'origen_nuevo' => 'tarea',
            'retroalimentacion_anterior' => $anterior['retroalimentacion'] ?? null,
            'retroalimentacion_nueva' => $calificacion->retroalimentacion,
            'publicada_anterior_at' => $anterior['publicada_at'] ?? null,
            'publicada_nueva_at' => $calificacion->publicada_at,
            'cambiado_por' => $usuario->id,
            'cambiado_at' => now(),
        ]);
    }

    private function bloquearTarea(AulaVirtual $aula, AulaTarea $tarea): AulaTarea
    {
        return AulaTarea::query()
            ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->with(['actividad.contenido.seccion', 'modalidades'])
            ->lockForUpdate()
            ->findOrFail($tarea->id);
    }

    private function bloquearAulaEditable(AulaVirtual $aula): void
    {
        $aulaBloqueada = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id);
        if (! in_array($aulaBloqueada->estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages(['aula' => 'El aula ya no permite modificar tareas.']);
        }
    }
}
