<?php

namespace App\Services\Campus\Evaluaciones;

use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;

use App\Models\AulaActividad;
use App\Models\AulaContenido;
use App\Models\AulaEvaluacion;
use App\Models\AulaEvaluacionHistorialRespuesta;
use App\Models\AulaEvaluacionIntento;
use App\Models\AulaEvaluacionIntentoOpcion;
use App\Models\AulaEvaluacionIntentoPregunta;
use App\Models\AulaEvaluacionPregunta;
use App\Models\AulaHistorialCalificacion;
use App\Models\AulaCalificacion;
use App\Models\AulaPregunta;
use App\Models\AulaPreguntaOpcion;
use App\Models\AulaPreguntaRespuestaAceptada;
use App\Models\AulaPreguntaVersion;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionarEvaluacionesCampusService
{
    public function guardar(AulaVirtual $aula, AulaSeccion $seccion, User $actor, array $datos, ?AulaEvaluacion $evaluacion = null): AulaEvaluacion
    {
        return DB::transaction(function () use ($aula, $seccion, $actor, $datos, $evaluacion): AulaEvaluacion {
            $this->bloquearAulaEditable($aula);
            abort_unless((int) $seccion->aula_virtual_id === (int) $aula->id, 404);

            if ($evaluacion) {
                $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
                if ($evaluacion->congelada_at) {
                    throw ValidationException::withMessages(['evaluacion' => 'Una evaluación publicada no puede reconfigurarse.']);
                }
                $contenido = $evaluacion->actividad->contenido;
                $actividad = $evaluacion->actividad;
                $contenido->aula_seccion_id = $seccion->id;
            } else {
                $orden = ((int) AulaContenido::query()->where('aula_seccion_id', $seccion->id)->lockForUpdate()->max('orden')) + 1;
                $contenido = new AulaContenido(['tipo' => 'evaluacion', 'orden' => $orden, 'estado' => 'borrador', 'creado_por' => $actor->id]);
                $contenido->aula_seccion_id = $seccion->id;
                $actividad = new AulaActividad();
            }

            $contenido->fill(['titulo' => $datos['titulo'], 'descripcion' => $datos['descripcion'] ?? null])->save();
            $actividad->fill([
                'aula_contenido_id' => $contenido->id,
                'aula_bloque_calificacion_id' => $datos['aula_bloque_calificacion_id'] ?? null,
                'categoria' => $datos['categoria'],
                'categoria_otro' => null,
                'puntos_maximos' => $datos['puntos_maximos'],
                'fecha_actividad' => $datos['disponible_desde'] ?? null,
            ])->save();

            $evaluacion ??= new AulaEvaluacion(['aula_actividad_id' => $actividad->id]);
            $evaluacion->fill([
                'disponible_desde' => $datos['disponible_desde'] ?? null,
                'cierre_at' => $datos['cierre_at'] ?? null,
                'duracion_minutos' => $datos['duracion_minutos'] ?? null,
                'intentos_maximos' => $datos['intentos_maximos'] ?? 1,
                'metodo_calificacion_intentos' => $datos['metodo_calificacion_intentos'],
                'barajar_preguntas' => (bool) ($datos['barajar_preguntas'] ?? false),
                'barajar_opciones' => (bool) ($datos['barajar_opciones'] ?? false),
                'navegacion' => $datos['navegacion'],
                'modo_resultados' => $datos['modo_resultados'],
                'mostrar_respuestas_correctas' => false,
            ])->save();

            return $evaluacion->fresh(['actividad.contenido.seccion']);
        }, 3);
    }

    public function agregarPregunta(AulaVirtual $aula, AulaEvaluacion $evaluacion, User $actor, array $datos): AulaEvaluacionPregunta
    {
        return DB::transaction(function () use ($aula, $evaluacion, $actor, $datos): AulaEvaluacionPregunta {
            $this->bloquearAulaEditable($aula);
            $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
            if ($evaluacion->congelada_at) {
                throw ValidationException::withMessages(['pregunta' => 'No se pueden agregar preguntas a una evaluación publicada.']);
            }

            $version = $this->crearVersionPregunta($aula, $actor, $datos);
            $orden = ((int) $evaluacion->preguntas()->lockForUpdate()->max('orden')) + 1;

            return AulaEvaluacionPregunta::query()->create([
                'aula_evaluacion_id' => $evaluacion->id,
                'aula_pregunta_version_id' => $version->id,
                'puntos_maximos' => $datos['puntos_maximos'],
                'orden' => $orden,
            ]);
        }, 3);
    }

    private function crearVersionPregunta(AulaVirtual $aula, User $actor, array $datos, ?AulaPregunta $pregunta = null): AulaPreguntaVersion
    {
        $this->validarDefinicionPregunta($datos);
        $pregunta ??= AulaPregunta::query()->create(['aula_virtual_id' => $aula->id, 'creado_por' => $actor->id]);
        $version = AulaPreguntaVersion::query()->create([
            'aula_pregunta_id' => $pregunta->id,
            'numero_version' => ((int) AulaPreguntaVersion::query()->where('aula_pregunta_id', $pregunta->id)->max('numero_version')) + 1,
            'tipo' => $datos['tipo'],
            'enunciado' => $datos['enunciado'],
            'modo_calificacion' => $datos['modo_calificacion'],
            'distingue_mayusculas' => $datos['tipo'] === 'respuesta_corta' && (bool) ($datos['distingue_mayusculas'] ?? false),
            'creada_por' => $actor->id,
        ]);

        $opcionesDefinidas = collect($datos['opciones'] ?? [])->filter(fn ($opcion) => filled($opcion['texto'] ?? null))->values();
        foreach ($opcionesDefinidas as $indice => $opcion) {
            AulaPreguntaOpcion::query()->create([
                'aula_pregunta_version_id' => $version->id,
                'texto' => trim($opcion['texto']),
                'es_correcta' => (bool) ($opcion['es_correcta'] ?? false),
                'orden' => $indice + 1,
            ]);
        }
        foreach ($datos['respuestas_aceptadas'] ?? [] as $respuesta) {
            if (filled($respuesta)) {
                AulaPreguntaRespuestaAceptada::query()->create(['aula_pregunta_version_id' => $version->id, 'respuesta' => trim($respuesta)]);
            }
        }

        return $version;
    }

    public function revisionConstructor(AulaEvaluacion $evaluacion): string
    {
        $evaluacion->loadMissing(['actividad.contenido', 'preguntas']);
        return hash('sha256', serialize([
            $evaluacion->getAttributes(), $evaluacion->actividad->getAttributes(),
            $evaluacion->actividad->contenido->getAttributes(),
            $evaluacion->preguntas->sortBy('id')->map(fn ($item) => $item->getAttributes())->values()->all(),
        ]));
    }

    public function guardarConstructor(AulaVirtual $aula, AulaSeccion $seccion, User $actor, array $datos, array $preguntas, ?AulaEvaluacion $evaluacion = null, ?string $revision = null, array $nuevosArchivos = []): AulaEvaluacion
    {
        return DB::transaction(function () use ($aula, $seccion, $actor, $datos, $preguntas, $evaluacion, $revision, $nuevosArchivos) {
            $this->bloquearAulaEditable($aula);
            if ($evaluacion) {
                $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
                if ($evaluacion->congelada_at || $evaluacion->intentos()->exists() || $revision !== $this->revisionConstructor($evaluacion)) {
                    throw ValidationException::withMessages(['evaluacion' => 'El borrador cambió o fue publicado. Abre nuevamente la evaluación antes de guardar.']);
                }
            }
            $evaluacion = $this->guardar($aula, $seccion, $actor, $datos, $evaluacion);
            $actuales = $evaluacion->preguntas()->with(['preguntaVersion.pregunta', 'preguntaVersion.opciones', 'preguntaVersion.respuestasAceptadas', 'preguntaVersion.archivos.archivo'])->get()->keyBy('id');
            if ($actuales->contains(fn ($item) => $item->aula_evaluacion_estimulo_id
                || $item->preguntaVersion->congelada_at
                || $item->preguntaVersion->url_externa
                || $item->preguntaVersion->opciones->contains(fn ($opcion) => $opcion->archivo_id))) {
                throw ValidationException::withMessages(['evaluacion' => 'Este borrador contiene preguntas o recursos que requieren el editor correspondiente.']);
            }
            $archivosPermitidos = $actuales->flatMap(fn ($item) => $item->preguntaVersion->archivos)->keyBy('id');
            $ids = collect($preguntas)->pluck('id')->filter()->map(fn ($id) => (int) $id);
            if ($ids->duplicates()->isNotEmpty() || $ids->diff($actuales->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['preguntas' => 'Las preguntas no corresponden a este borrador.']);
            }
            // Solo se desvinculan preguntas de borradores; las versiones del banco se conservan.
            $evaluacion->preguntas()->whereNotIn('id', $ids)->delete();
            $desplazamiento = (int) $actuales->max('orden') + count($preguntas) + 1;
            $evaluacion->preguntas()->increment('orden', $desplazamiento);
            foreach ($actuales as $actual) {
                $actual->orden += $desplazamiento;
                $actual->syncOriginalAttribute('orden');
            }
            foreach ($preguntas as $indice => $definicion) {
                $vinculo = $actuales->get($definicion['id'] ?? null);
                try {
                    $this->validarDefinicionPregunta($definicion);
                    $version = $vinculo?->preguntaVersion;
                    $vinculos = collect($definicion['archivos'] ?? $version?->archivos->pluck('id')->all() ?? [])->unique()->values();
                    if ($vinculos->diff($archivosPermitidos->keys())->isNotEmpty()) {
                        throw ValidationException::withMessages(['archivos' => 'Un recurso no pertenece a este borrador.']);
                    }
                    $idsArchivos = $vinculos->map(fn ($id) => $archivosPermitidos->get($id)->archivo)->concat($nuevosArchivos[$indice] ?? [])->unique('id')->values();
                    if ($idsArchivos->contains(fn ($archivo) => $archivo->estado !== 'disponible')) {
                        throw ValidationException::withMessages(['archivos' => 'Hay un archivo que ya no está disponible.']);
                    }
                    $archivosAnteriores = $version?->archivos->sortBy('orden')->pluck('archivo_id')->values()->all() ?? [];
                    if (! $version || ! $this->mismaDefinicion($version, $definicion) || $archivosAnteriores !== $idsArchivos->pluck('id')->all()) {
                        $version = $this->crearVersionPregunta($aula, $actor, $definicion, $version?->pregunta);
                        foreach ($idsArchivos as $ordenArchivo => $archivo) {
                            $version->archivos()->create(['archivo_id' => $archivo->id, 'orden' => $ordenArchivo + 1]);
                        }
                    }
                } catch (ValidationException $exception) {
                    $errores = [];
                    foreach ($exception->errors() as $campo => $mensajes) {
                        $errores["preguntas.{$indice}.{$campo}"] = $mensajes;
                    }
                    throw ValidationException::withMessages($errores);
                }
                $vinculo ??= new AulaEvaluacionPregunta(['aula_evaluacion_id' => $evaluacion->id]);
                $vinculo->fill(['aula_pregunta_version_id' => $version->id, 'puntos_maximos' => $definicion['puntos_maximos'], 'orden' => $indice + 1])->save();
            }
            return $evaluacion;
        }, 3);
    }

    private function mismaDefinicion(AulaPreguntaVersion $version, array $datos): bool
    {
        return $version->tipo === $datos['tipo']
            && $version->enunciado === $datos['enunciado']
            && $version->modo_calificacion === $datos['modo_calificacion']
            && $version->distingue_mayusculas === (bool) ($datos['distingue_mayusculas'] ?? false)
            && $version->opciones->sortBy('orden')->map(fn ($opcion) => [
                'texto' => $opcion->texto, 'es_correcta' => (bool) $opcion->getRawOriginal('es_correcta'),
            ])->values()->all() === collect($datos['opciones'] ?? [])->map(fn ($opcion) => [
                'texto' => trim($opcion['texto']), 'es_correcta' => (bool) $opcion['es_correcta'],
            ])->values()->all()
            && $version->respuestasAceptadas->pluck('respuesta')->sort()->values()->all()
                === collect($datos['respuestas_aceptadas'] ?? [])->map(fn ($respuesta) => trim($respuesta))->sort()->values()->all();
    }

    public function publicar(AulaVirtual $aula, AulaEvaluacion $evaluacion, ?string $revision = null): void
    {
        DB::transaction(function () use ($aula, $evaluacion, $revision): void {
            $this->bloquearAulaEditable($aula);
            $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
            if ($revision !== null && ($evaluacion->congelada_at || $revision !== $this->revisionConstructor($evaluacion))) {
                throw ValidationException::withMessages(['evaluacion' => 'El borrador cambió. Revísalo nuevamente antes de publicar.']);
            }
            if ($evaluacion->preguntas()->count() === 0) {
                throw ValidationException::withMessages(['evaluacion' => 'Agrega al menos una pregunta antes de publicar.']);
            }
            if (round((float) $evaluacion->preguntas()->sum('puntos_maximos'), 2) !== round((float) $evaluacion->actividad->puntos_maximos, 2)) {
                throw ValidationException::withMessages(['evaluacion' => 'La suma de puntos de las preguntas debe coincidir con los puntos máximos.']);
            }
            $ahora = now();
            $evaluacion->preguntas()->with('preguntaVersion')->get()->each(fn ($item) => $item->preguntaVersion->update(['congelada_at' => $ahora]));
            $evaluacion->update(['congelada_at' => $ahora]);
            $evaluacion->actividad->contenido->update(['estado' => 'publicado', 'publicado_at' => $ahora]);
        }, 3);
    }

    public function ocultar(AulaVirtual $aula, AulaEvaluacion $evaluacion): void
    {
        DB::transaction(function () use ($aula, $evaluacion): void {
            $this->bloquearAulaEditable($aula);
            $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
            $evaluacion->actividad->contenido->update(['estado' => 'borrador', 'publicado_at' => null]);
        }, 3);
    }

    public function liberarResultados(AulaVirtual $aula, AulaEvaluacion $evaluacion, User $actor): void
    {
        DB::transaction(function () use ($aula, $evaluacion, $actor): void {
            $estado = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id)->estado;
            abort_unless(in_array($estado, ['activa', 'cerrada'], true), 403);
            $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
            if ($evaluacion->modo_resultados !== 'manual') {
                throw ValidationException::withMessages(['evaluacion' => 'Esta evaluación no utiliza liberación manual.']);
            }
            $evaluacion->update(['resultados_liberados_por' => $actor->id, 'resultados_liberados_at' => now()]);
        }, 3);
    }

    public function iniciar(AulaVirtual $aula, AulaEvaluacion $evaluacion, Matricula $matricula): AulaEvaluacionIntento
    {
        $resultado = DB::transaction(function () use ($aula, $evaluacion, $matricula): AulaEvaluacionIntento|string {
            $evaluacion = $this->bloquearEvaluacion($aula, $evaluacion);
            $matricula = Matricula::query()->whereKey($matricula->id)->lockForUpdate()->firstOrFail();
            $this->validarParticipante($aula, $evaluacion, $matricula);

            $activo = AulaEvaluacionIntento::query()->where('aula_evaluacion_id', $evaluacion->id)->where('matricula_id', $matricula->id)->where('estado', 'en_curso')->lockForUpdate()->first();
            if ($activo) {
                if (now()->gte($activo->vence_at)) {
                    $this->finalizarBloqueado($activo, 'tiempo');
                } else {
                    return $activo;
                }
            }

            $condiciones = CondicionesIndividualesCampusService::evaluacion($evaluacion, $evaluacion->excepciones()->where('matricula_id', $matricula->id)->whereNull('revocado_at')->get(), $aula);
            if (($condiciones['desde'] && now()->lt($condiciones['desde'])) || ($condiciones['cierre_efectivo'] && now()->gte($condiciones['cierre_efectivo']))) {
                return 'La evaluación no está disponible en este momento.';
            }
            $usados = AulaEvaluacionIntento::query()->where('aula_evaluacion_id', $evaluacion->id)->where('matricula_id', $matricula->id)->count();
            $maximos = $condiciones['intentos'];
            if ($maximos !== null && $usados >= $maximos) {
                return 'Ya utilizaste los intentos disponibles.';
            }

            $inicio = now();
            $vence = $this->calcularVencimiento($condiciones, $inicio);
            if ($vence->lte($inicio)) {
                return 'La evaluación ya cerró.';
            }
            $intento = AulaEvaluacionIntento::query()->create([
                'aula_evaluacion_id' => $evaluacion->id, 'matricula_id' => $matricula->id,
                'numero_intento' => $usados + 1, 'estado' => 'en_curso', 'iniciado_at' => $inicio,
                'vence_at' => $vence, 'orden_actual' => 1,
            ]);

            $preguntas = $evaluacion->preguntas()->with('preguntaVersion.opciones')->orderBy('orden')->get();
            if ($evaluacion->barajar_preguntas) {
                $preguntas = $preguntas->shuffle();
            }
            foreach ($preguntas->values() as $indice => $pregunta) {
                $snapshot = AulaEvaluacionIntentoPregunta::query()->create([
                    'aula_evaluacion_intento_id' => $intento->id,
                    'aula_evaluacion_pregunta_id' => $pregunta->id,
                    'orden' => $indice + 1,
                ]);
                $opciones = $pregunta->preguntaVersion->opciones->sortBy('orden');
                if ($evaluacion->barajar_opciones) {
                    $opciones = $opciones->shuffle();
                }
                foreach ($opciones->values() as $posicion => $opcion) {
                    AulaEvaluacionIntentoOpcion::query()->create([
                        'aula_evaluacion_intento_pregunta_id' => $snapshot->id,
                        'aula_pregunta_opcion_id' => $opcion->id,
                        'orden' => $posicion + 1,
                        'seleccionada' => false,
                    ]);
                }
            }

            return $intento->fresh(['preguntas.opciones.preguntaOpcion', 'preguntas.evaluacionPregunta.preguntaVersion']);
        }, 3);
        if (is_string($resultado)) {
            throw ValidationException::withMessages(['intento' => $resultado]);
        }
        return $resultado;
    }

    public function guardarRespuesta(AulaEvaluacionIntento $intento, AulaEvaluacionIntentoPregunta $pregunta, int $revision, ?string $texto, array $opciones, ?\App\Models\AulaArchivo $archivo = null): AulaEvaluacionIntentoPregunta
    {
        $resultado = DB::transaction(function () use ($intento, $pregunta, $revision, $texto, $opciones, $archivo): ?AulaEvaluacionIntentoPregunta {
            $intento = AulaEvaluacionIntento::query()->with('evaluacion')->lockForUpdate()->findOrFail($intento->id);
            $pregunta = AulaEvaluacionIntentoPregunta::query()->with('opciones')->lockForUpdate()->findOrFail($pregunta->id);
            abort_unless((int) $pregunta->aula_evaluacion_intento_id === (int) $intento->id, 404);
            if ($intento->estado !== 'en_curso') {
                throw ValidationException::withMessages(['respuesta' => 'El intento ya fue finalizado.']);
            }
            if (now()->gte($intento->vence_at)) {
                $this->finalizarBloqueado($intento, 'tiempo');
                return null;
            }
            if ($pregunta->revision_respuesta !== $revision) {
                throw ValidationException::withMessages(['respuesta' => 'La respuesta cambió en otra solicitud. Recarga antes de continuar.']);
            }

            if ($intento->evaluacion->navegacion === 'secuencial' && (int) $pregunta->orden !== (int) $intento->orden_actual) {
                throw ValidationException::withMessages(['respuesta' => 'La navegación secuencial no permite responder otra pregunta.']);
            }

            $permitidas = $pregunta->opciones->pluck('aula_pregunta_opcion_id')->map(fn ($id) => (int) $id);
            $seleccionadas = collect($opciones)->map(fn ($id) => (int) $id)->unique();
            if ($seleccionadas->diff($permitidas)->isNotEmpty()) {
                throw ValidationException::withMessages(['opciones' => 'Una opción no pertenece a esta pregunta.']);
            }
            $tipo = $pregunta->evaluacionPregunta()->with('preguntaVersion')->firstOrFail()->preguntaVersion->tipo;
            if ($archivo && ($tipo !== 'entrega_archivo' || $archivo->estado !== 'disponible')) {
                throw ValidationException::withMessages(['archivo' => 'Esta pregunta no admite ese archivo.']);
            }
            if ($tipo === 'entrega_archivo') {
                if (filled($texto) || $seleccionadas->isNotEmpty()) {
                    throw ValidationException::withMessages(['respuesta' => 'Adjunta un archivo para responder esta pregunta.']);
                }
                if ($archivo) {
                    $pregunta->archivos()->create([
                        'archivo_id' => $archivo->id,
                        'orden' => ((int) $pregunta->archivos()->max('orden')) + 1,
                    ]);
                }
                if (! $pregunta->archivos()->exists()) {
                    throw ValidationException::withMessages(['archivo' => 'Selecciona un archivo antes de guardar.']);
                }
            }
            if (in_array($tipo, ['seleccion_unica', 'verdadero_falso'], true) && $seleccionadas->count() > 1) {
                throw ValidationException::withMessages(['opciones' => 'Esta pregunta permite seleccionar una sola opción.']);
            }
            AulaEvaluacionIntentoOpcion::query()->where('aula_evaluacion_intento_pregunta_id', $pregunta->id)->update(['seleccionada' => false]);
            if ($seleccionadas->isNotEmpty()) {
                AulaEvaluacionIntentoOpcion::query()->where('aula_evaluacion_intento_pregunta_id', $pregunta->id)->whereIn('aula_pregunta_opcion_id', $seleccionadas)->update(['seleccionada' => true]);
            }
            $respondida = $tipo === 'entrega_archivo' || filled($texto) || $seleccionadas->isNotEmpty();
            $pregunta->update([
                'respuesta_texto' => filled($texto) ? trim($texto) : null,
                'respondida_at' => $respondida ? now() : null,
                'guardada_at' => now(),
                'revision_respuesta' => $revision + 1,
            ]);
            if ($intento->evaluacion->navegacion === 'secuencial') {
                $total = AulaEvaluacionIntentoPregunta::query()->where('aula_evaluacion_intento_id', $intento->id)->count();
                $intento->update(['orden_actual' => min($total, $pregunta->orden + 1)]);
            }

            return $pregunta->fresh(['opciones', 'archivos.archivo']);
        }, 3);

        if (! $resultado) {
            throw ValidationException::withMessages(['respuesta' => 'El tiempo de la evaluación finalizó.']);
        }

        return $resultado;
    }

    public function finalizar(AulaEvaluacionIntento $intento, string $motivo = 'manual'): void
    {
        DB::transaction(function () use ($intento, $motivo): void {
            $bloqueado = AulaEvaluacionIntento::query()->lockForUpdate()->findOrFail($intento->id);
            if ($bloqueado->estado === 'enviado') {
                return;
            }
            $motivo = now()->gte($bloqueado->vence_at) ? 'tiempo' : $motivo;
            $this->finalizarBloqueado($bloqueado, $motivo);
        }, 3);
    }

    public function calificarManual(AulaEvaluacionIntentoPregunta $pregunta, User $actor, float $puntos, ?string $retroalimentacion, string $motivo): void
    {
        DB::transaction(function () use ($pregunta, $actor, $puntos, $retroalimentacion, $motivo): void {
            $pregunta = AulaEvaluacionIntentoPregunta::query()->with(['intento.evaluacion.actividad', 'evaluacionPregunta'])->lockForUpdate()->findOrFail($pregunta->id);
            abort_unless($pregunta->intento->estado === 'enviado', 422);
            if ($puntos > (float) $pregunta->evaluacionPregunta->puntos_maximos) {
                throw ValidationException::withMessages(['puntos_obtenidos' => 'La puntuación supera el máximo de la pregunta.']);
            }
            AulaEvaluacionHistorialRespuesta::query()->create([
                'aula_evaluacion_intento_pregunta_id' => $pregunta->id,
                'puntos_anteriores' => $pregunta->puntos_obtenidos,
                'puntos_nuevos' => $puntos,
                'origen_anterior' => $pregunta->origen_puntuacion,
                'origen_nuevo' => $pregunta->origen_puntuacion ? 'ajuste_manual' : 'manual',
                'retroalimentacion_anterior' => $pregunta->retroalimentacion,
                'retroalimentacion_nueva' => $retroalimentacion,
                'motivo' => $motivo,
                'cambiado_por' => $actor->id,
                'cambiado_at' => now(),
            ]);
            $pregunta->update([
                'puntos_obtenidos' => $puntos,
                'origen_puntuacion' => $pregunta->origen_puntuacion ? 'ajuste_manual' : 'manual',
                'retroalimentacion' => $retroalimentacion,
                'calificada_por' => $actor->id,
                'calificada_at' => now(),
            ]);
            $this->consolidar($pregunta->intento, $actor);
        }, 3);
    }

    private function finalizarBloqueado(AulaEvaluacionIntento $intento, string $motivo): void
    {
        $intento->load(['preguntas.evaluacionPregunta.preguntaVersion.opciones', 'preguntas.evaluacionPregunta.preguntaVersion.respuestasAceptadas', 'preguntas.opciones']);
        foreach ($intento->preguntas as $respuesta) {
            $version = $respuesta->evaluacionPregunta->preguntaVersion;
            if ($version->modo_calificacion !== 'automatica') {
                continue;
            }
            $correcta = false;
            if (in_array($version->tipo, ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'], true)) {
                $esperadas = $version->opciones->where('es_correcta', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
                $elegidas = $respuesta->opciones->where('seleccionada', true)->pluck('aula_pregunta_opcion_id')->map(fn ($id) => (int) $id)->sort()->values();
                $correcta = $esperadas->all() === $elegidas->all();
            } elseif ($version->tipo === 'respuesta_corta') {
                $valor = trim((string) $respuesta->respuesta_texto);
                $normalizar = fn ($texto) => $version->distingue_mayusculas ? trim((string) $texto) : mb_strtolower(trim((string) $texto));
                $correcta = $version->respuestasAceptadas->contains(fn ($aceptada) => $normalizar($aceptada->getRawOriginal('respuesta')) === $normalizar($valor));
            }
            $puntos = $correcta ? (float) $respuesta->evaluacionPregunta->puntos_maximos : 0;
            $respuesta->update(['puntos_automaticos' => $puntos, 'puntos_obtenidos' => $puntos, 'origen_puntuacion' => 'automatica', 'calificada_at' => now()]);
        }
        $intento->update(['estado' => 'enviado', 'enviado_at' => now(), 'motivo_finalizacion' => $motivo]);
        $this->consolidar($intento->fresh('preguntas'), null);
    }

    private function consolidar(AulaEvaluacionIntento $intento, ?User $actor): void
    {
        $intento->loadMissing(['preguntas', 'evaluacion.actividad']);
        if ($intento->preguntas->contains(fn ($pregunta) => $pregunta->puntos_obtenidos === null)) {
            return;
        }
        $evaluacion = $intento->evaluacion;
        $intentos = AulaEvaluacionIntento::query()->where('aula_evaluacion_id', $evaluacion->id)->where('matricula_id', $intento->matricula_id)->where('estado', 'enviado')->with('preguntas')->orderBy('numero_intento')->get()->filter(fn ($item) => $item->preguntas->doesntContain(fn ($pregunta) => $pregunta->puntos_obtenidos === null));
        if ($intentos->isEmpty()) {
            return;
        }
        $totales = $intentos->map(fn ($item) => (float) $item->preguntas->sum('puntos_obtenidos'));
        $puntos = match ($evaluacion->metodo_calificacion_intentos) {
            'primero' => $totales->first(), 'ultimo' => $totales->last(), 'promedio' => $totales->avg(), default => $totales->max(),
        };
        $calificacion = AulaCalificacion::query()->lockForUpdate()->firstOrNew(['aula_actividad_id' => $evaluacion->aula_actividad_id, 'matricula_id' => $intento->matricula_id]);
        if ($calificacion->exists && $calificacion->origen_puntuacion === 'ajuste_manual') {
            return;
        }
        $anterior = $calificacion->getAttributes();
        $calificacion->fill(['puntos_obtenidos' => $puntos, 'estado' => 'calificada', 'origen_puntuacion' => 'evaluacion', 'calificada_por' => $actor?->id, 'calificada_at' => now()])->save();
        AulaHistorialCalificacion::query()->create([
            'aula_calificacion_id' => $calificacion->id, 'tipo_cambio' => $anterior === [] ? 'registro' : 'recalculo',
            'puntos_anteriores' => $anterior['puntos_obtenidos'] ?? null, 'puntos_nuevos' => $puntos,
            'estado_anterior' => $anterior['estado'] ?? null, 'estado_nuevo' => 'calificada',
            'origen_anterior' => $anterior['origen_puntuacion'] ?? null, 'origen_nuevo' => 'evaluacion',
            'publicada_anterior_at' => $anterior['publicada_at'] ?? null, 'publicada_nueva_at' => $calificacion->publicada_at,
            'cambiado_por' => $actor?->id, 'cambiado_at' => now(),
        ]);
    }

    private function validarDefinicionPregunta(array $datos): void
    {
        $tipo = $datos['tipo'];
        $automaticos = ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'];
        if ((in_array($tipo, $automaticos, true) && $datos['modo_calificacion'] !== 'automatica')
            || (in_array($tipo, ['respuesta_abierta', 'entrega_archivo'], true) && $datos['modo_calificacion'] !== 'manual')) {
            throw ValidationException::withMessages(['modo_calificacion' => 'El modo de calificación no corresponde al tipo de pregunta.']);
        }
        $opciones = collect($datos['opciones'] ?? [])->filter(fn ($opcion) => filled($opcion['texto'] ?? null));
        $correctas = $opciones->where('es_correcta', true)->count();
        if (in_array($tipo, ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'], true)) {
            $valida = $opciones->count() >= 2 && ($tipo === 'seleccion_multiple' ? $correctas >= 1 : $correctas === 1);
            if ($tipo === 'verdadero_falso') {
                $valida = $opciones->count() === 2 && $correctas === 1;
            }
            if (! $valida) {
                throw ValidationException::withMessages(['opciones' => 'Revisa la cantidad de opciones y las respuestas correctas.']);
            }
        }
        if ($tipo === 'respuesta_corta' && $datos['modo_calificacion'] === 'automatica' && collect($datos['respuestas_aceptadas'] ?? [])->filter()->isEmpty()) {
            throw ValidationException::withMessages(['respuestas_aceptadas' => 'Agrega al menos una respuesta aceptada.']);
        }
    }

    private function validarParticipante(AulaVirtual $aula, AulaEvaluacion $evaluacion, Matricula $matricula): void
    {
        abort_unless((int) $matricula->grupo_id === (int) $aula->grupo_id && in_array($matricula->estado, ['activa', 'finalizada'], true), 403);
        abort_unless($aula->estado === 'activa' && $evaluacion->actividad->contenido->estado === 'publicado' && $evaluacion->actividad->contenido->seccion->estado === 'publicada', 403);
    }

    private function calcularVencimiento(array $condiciones, CarbonInterface $inicio): CarbonInterface
    {
        $limites = collect();
        if ($condiciones['duracion']) $limites->push($inicio->copy()->addMinutes($condiciones['duracion']));
        if ($condiciones['cierre_efectivo']) $limites->push($condiciones['cierre_efectivo']->copy());
        return $limites->isEmpty() ? $inicio->copy()->addYear() : $limites->sortBy(fn ($fecha) => $fecha->timestamp)->first();
    }

    private function bloquearEvaluacion(AulaVirtual $aula, AulaEvaluacion $evaluacion): AulaEvaluacion
    {
        return AulaEvaluacion::query()->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->with(['actividad.contenido.seccion'])->lockForUpdate()->findOrFail($evaluacion->id);
    }

    private function bloquearAulaEditable(AulaVirtual $aula): void
    {
        $estado = AulaVirtual::query()->lockForUpdate()->findOrFail($aula->id)->estado;
        if (! in_array($estado, ['preparacion', 'activa'], true)) {
            throw ValidationException::withMessages(['aula' => 'El aula ya no permite modificar evaluaciones.']);
        }
    }
}
