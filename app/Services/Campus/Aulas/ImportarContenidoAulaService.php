<?php

namespace App\Services\Campus\Aulas;

use App\Models\AulaArchivo;
use App\Models\AulaContenido;
use App\Models\AulaEvaluacion;
use App\Models\AulaVirtual;
use App\Models\User;
use App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportarContenidoAulaService
{
    public const TIPOS = [
        'material' => 'Materiales', 'tarea' => 'Tareas', 'evaluacion' => 'Evaluaciones',
        'actividad_manual' => 'Actividades de calificación', 'foro' => 'Foros',
    ];

    public function __construct(
        private readonly AutorizarAulaVirtualService $autorizacion,
        private readonly GestionarArchivoPrivadoCampusService $archivos,
    ) {}

    public function autorizar(User $actor, AulaVirtual $destino, AulaVirtual $origen): void
    {
        Gate::forUser($actor)->authorize('manageSections', $destino);
        abort_unless($origen->id !== $destino->id && $this->autorizacion->puedeVerComoDocente($actor, $origen), 403);
    }

    private function plan(AulaVirtual $destino, AulaVirtual $origen, array $seleccion): array
    {
        $secciones = $origen->secciones()->with([
            'contenidos' => fn ($query) => $query->orderBy('orden')->orderBy('id'),
            'contenidos.actividad.bloqueCalificacion',
        ])->orderBy('orden')->orderBy('id')->get();
        $contenidos = $secciones->flatMap->contenidos;
        $bloques = $origen->bloquesCalificacion()->orderBy('orden')->orderBy('id')->get();
        $idsSecciones = collect($seleccion['secciones'] ?? [])->map(fn ($id) => (int) $id);
        $idsContenidos = collect($seleccion['contenidos'] ?? [])->map(fn ($id) => (int) $id);
        $idsBloques = collect($seleccion['bloques'] ?? [])->map(fn ($id) => (int) $id);
        abort_if($idsSecciones->diff($secciones->pluck('id'))->isNotEmpty() || $idsContenidos->diff($contenidos->pluck('id'))->isNotEmpty() || $idsBloques->diff($bloques->pluck('id'))->isNotEmpty(), 403);
        if (! empty($seleccion['todo'])) {
            $idsSecciones = $secciones->pluck('id');
            $idsBloques = $bloques->pluck('id');
        }

        $elegidos = $contenidos->filter(fn ($contenido) => $idsContenidos->contains($contenido->id)
            || $idsSecciones->contains($contenido->aula_seccion_id)
            || in_array($contenido->tipo, $seleccion['tipos'] ?? [], true));
        $incluidos = $elegidos->reject(fn ($item) => $idsContenidos->contains($item->id));
        $seccionesDirectas = $idsSecciones;
        $bloquesDirectos = $idsBloques;
        $idsSecciones = $idsSecciones->merge($elegidos->pluck('aula_seccion_id'))->unique();
        $idsBloques = $idsBloques->merge($elegidos->pluck('actividad.aula_bloque_calificacion_id')->filter())->unique();
        abort_if($idsBloques->diff($bloques->pluck('id'))->isNotEmpty(), 403);
        if ($idsSecciones->isEmpty() && $idsBloques->isEmpty()) {
            throw ValidationException::withMessages(['contenidos' => 'Selecciona al menos una sección, contenido o bloque.']);
        }

        $secciones = $secciones->whereIn('id', $idsSecciones);
        $bloques = $bloques->whereIn('id', $idsBloques);
        $resumen = [
            'origen' => $origen->grupoHistorico->nombre.' · Aula '.$origen->id,
            'destino' => $destino->grupoHistorico->nombre.' · Aula '.$destino->id,
            'reutiliza_general' => $secciones->contains(fn ($seccion) => $this->esGeneral($seccion->titulo))
                && $destino->secciones()->where('titulo', 'Información general')->exists(),
            'por_tipo' => $elegidos->countBy('tipo')->all(),
            'total' => $elegidos->count(),
            'incluidos' => $incluidos->count(),
            'titulos_incluidos' => $incluidos->map(fn ($item) =>
                (self::TIPOS[$item->tipo] ?? 'Otros').' · '.$item->titulo
            )->values()->all(),
            'secciones' => $secciones->count(),
            'bloques' => $bloques->count(),
            'secciones_adicionales' => $secciones->whereNotIn('id', $seccionesDirectas)->pluck('titulo')->all(),
            'bloques_adicionales' => $bloques->whereNotIn('id', $bloquesDirectos)->pluck('titulo')->all(),
        ];
        $firma = hash_hmac('sha256', serialize([
            $seleccion['token'], $resumen,
            $secciones->pluck('titulo', 'id')->all(), $bloques->pluck('titulo', 'id')->all(),
            $elegidos->map(fn ($item) => [$item->id, $item->tipo, $item->titulo,
                $item->aula_seccion_id, $item->actividad?->aula_bloque_calificacion_id])->all(),
        ]), config('app.key'));

        return compact('secciones', 'bloques', 'elegidos', 'resumen', 'firma');
    }

    public function resumen(User $actor, AulaVirtual $destino, AulaVirtual $origen, array $seleccion): array
    {
        $this->autorizar($actor, $destino, $origen);
        $plan = $this->plan($destino, $origen, $seleccion);

        return $plan['resumen'] + ['firma' => $plan['firma']];
    }

    public function ejecutar(User $actor, AulaVirtual $destino, AulaVirtual $origen, array $seleccion, string $clave): ?array
    {
        $this->autorizar($actor, $destino, $origen);
        $copiados = [];
        $reservada = false;
        try {
            return DB::transaction(function () use ($actor, $destino, $origen, $seleccion, $clave, &$copiados, &$reservada) {
                $aulas = AulaVirtual::query()->whereKey([$destino->id, $origen->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $destino = $aulas->get($destino->id);
                $origen = $aulas->get($origen->id);
                $this->autorizar($actor, $destino, $origen);

                if (! Cache::add($clave, true, now()->addDay())) {
                    return null;
                }
                $reservada = true;

                $plan = $this->plan($destino, $origen, $seleccion);
                if (! hash_equals($plan['firma'], $seleccion['firma'] ?? '')) {
                    throw ValidationException::withMessages(['contenidos' => 'La selección cambió. Revisa otra vez el resumen antes de importar.']);
                }
                $secciones = $plan['secciones'];
                $bloques = $plan['bloques'];
                $elegidos = $plan['elegidos'];

                $dias = $origen->grupoHistorico->fecha_inicio->diffInDays($destino->grupoHistorico->fecha_inicio, false);
                $mapaBloques = [];
                foreach ($bloques as $bloque) {
                    $nuevo = $destino->bloquesCalificacion()->create([
                        'titulo' => $this->tituloDisponible($destino->bloquesCalificacion(), $bloque->titulo),
                        'descripcion' => $bloque->descripcion,
                        'orden' => (int) $destino->bloquesCalificacion()->max('orden') + 1,
                    ]);
                    $mapaBloques[$bloque->id] = $nuevo->id;
                }

                $cantidadSecciones = 0;
                foreach ($secciones as $seccion) {
                    $general = $this->esGeneral($seccion->titulo);
                    $nueva = $general ? $destino->secciones()->where('titulo', 'Información general')->first() : null;
                    if (! $nueva) {
                        $nueva = $destino->secciones()->create([
                            'titulo' => $this->tituloDisponible($destino->secciones(), $seccion->titulo),
                            'descripcion' => $seccion->descripcion,
                            'orden' => (int) $destino->secciones()->max('orden') + 1,
                            'estado' => 'borrador',
                        ]);
                        $cantidadSecciones++;
                    }
                    $orden = (int) $nueva->contenidos()->max('orden');
                    foreach ($elegidos->where('aula_seccion_id', $seccion->id) as $contenido) {
                        $copia = $nueva->contenidos()->create(array_merge($contenido->only(['tipo', 'titulo', 'descripcion']), [
                            'orden' => ++$orden, 'estado' => 'borrador', 'creado_por' => $actor->id,
                        ]));
                        $this->copiarContenido($contenido, $copia, $destino, $actor, $mapaBloques, $dias, $copiados);
                    }
                }

                return ['secciones' => $cantidadSecciones, 'contenidos' => $elegidos->count(), 'bloques' => count($mapaBloques), 'archivos' => count($copiados)];
            });
        } catch (Throwable $exception) {
            foreach ($copiados as $archivo) {
                Storage::disk($archivo->disco)->delete($archivo->ruta_archivo);
            }
            if ($reservada) {
                Cache::forget($clave);
            }
            throw $exception;
        }
    }

    private function esGeneral(string $titulo): bool
    {
        return Str::lower(trim($titulo)) === 'información general';
    }

    private function tituloDisponible(HasMany $relacion, string $titulo): string
    {
        $candidato = $titulo;
        $numero = 1;
        while ((clone $relacion)->where('titulo', $candidato)->exists()) {
            $sufijo = ' (importado '.$numero++.')';
            $candidato = Str::limit($titulo, 150 - Str::length($sufijo), '').$sufijo;
        }
        return $candidato;
    }

    private function copiarContenido(AulaContenido $original, AulaContenido $copia, AulaVirtual $destino, User $actor, array $bloques, int $dias, array &$archivos): void
    {
        if ($original->tipo === 'material') {
            $material = $original->material()->firstOrFail();
            $copia->material()->create(array_merge($material->only(['tipo_recurso', 'url_externa', 'contenido_texto']), [
                'archivo_id' => $this->copiarArchivo($material->archivo, $destino, $actor, $archivos),
            ]));
        } elseif ($original->tipo === 'foro') {
            $foro = $original->foro()->firstOrFail();
            $copia->foro()->create($this->fechas($foro, ['disponible_desde', 'cierre_at'], $dias));
        } else {
            abort_unless(in_array($original->tipo, ['actividad_manual', 'tarea', 'evaluacion'], true), 422);
            $actividad = $original->actividad()->firstOrFail();
            $nueva = $copia->actividad()->create(array_merge($actividad->only(['categoria', 'categoria_otro', 'puntos_maximos']), $this->fechas($actividad, ['fecha_actividad'], $dias), [
                'aula_bloque_calificacion_id' => $bloques[$actividad->aula_bloque_calificacion_id] ?? null,
            ]));
            if ($original->tipo === 'tarea') {
                $tarea = $actividad->tarea()->firstOrFail();
                $nuevaTarea = $nueva->tarea()->create(array_merge($tarea->only(['permite_tardias', 'permite_reenvio', 'intentos_maximos', 'metodo_calificacion_intentos']), $this->fechas($tarea, ['disponible_desde', 'fecha_limite', 'cierre_entregas'], $dias)));
                foreach ($tarea->modalidades as $modalidad) {
                    $nuevaTarea->modalidades()->create(['modalidad' => $modalidad->modalidad]);
                }
            } elseif ($original->tipo === 'evaluacion') {
                $evaluacion = $actividad->evaluacion()->firstOrFail();
                $nuevaEvaluacion = $nueva->evaluacion()->create(array_merge($evaluacion->only(['duracion_minutos', 'intentos_maximos', 'metodo_calificacion_intentos', 'barajar_preguntas', 'barajar_opciones', 'navegacion', 'modo_resultados', 'mostrar_respuestas_correctas']), $this->fechas($evaluacion, ['disponible_desde', 'cierre_at'], $dias)));
                $this->copiarEvaluacion($evaluacion, $nuevaEvaluacion, $destino, $actor, $archivos);
            }
        }

        foreach ($original->vinculosArchivos()->with('archivo')->get() as $vinculo) {
            $copia->vinculosArchivos()->create(array_merge($vinculo->only(['titulo_visible', 'orden']), [
                'archivo_id' => $this->copiarArchivo($vinculo->archivo, $destino, $actor, $archivos),
            ]));
        }
    }

    private function copiarEvaluacion(AulaEvaluacion $original, AulaEvaluacion $copia, AulaVirtual $destino, User $actor, array &$archivos): void
    {
        $estimulos = [];
        foreach ($original->estimulos()->with('archivos.archivo')->get() as $estimulo) {
            $nuevo = $copia->estimulos()->create($estimulo->only(['titulo', 'contenido_texto', 'url_externa']));
            $estimulos[$estimulo->id] = $nuevo->id;
            foreach ($estimulo->archivos as $vinculo) {
                $nuevo->archivos()->create(['orden' => $vinculo->orden, 'archivo_id' => $this->copiarArchivo($vinculo->archivo, $destino, $actor, $archivos)]);
            }
        }
        foreach ($original->preguntas()->with(['preguntaVersion.pregunta', 'preguntaVersion.opciones.archivo', 'preguntaVersion.respuestasAceptadas', 'preguntaVersion.archivos.archivo'])->orderBy('orden')->get() as $vinculo) {
            $version = $vinculo->preguntaVersion;
            abort_unless($version && $version->pregunta->aula_virtual_id === $original->actividad->contenido->seccion->aula_virtual_id, 403);
            $pregunta = $destino->preguntas()->create(['creado_por' => $actor->id]);
            $nueva = $pregunta->versiones()->create(array_merge($version->only(['tipo', 'enunciado', 'modo_calificacion', 'distingue_mayusculas', 'url_externa']), [
                'numero_version' => 1, 'creada_por' => $actor->id,
            ]));
            foreach ($version->opciones as $opcion) {
                $nueva->opciones()->create(array_merge($opcion->only(['texto', 'es_correcta', 'orden']), ['archivo_id' => $this->copiarArchivo($opcion->archivo, $destino, $actor, $archivos)]));
            }
            foreach ($version->respuestasAceptadas as $respuesta) {
                $nueva->respuestasAceptadas()->create(['respuesta' => $respuesta->respuesta]);
            }
            foreach ($version->archivos as $archivo) {
                $nueva->archivos()->create(['orden' => $archivo->orden, 'archivo_id' => $this->copiarArchivo($archivo->archivo, $destino, $actor, $archivos)]);
            }
            abort_if($vinculo->aula_evaluacion_estimulo_id && ! isset($estimulos[$vinculo->aula_evaluacion_estimulo_id]), 403);
            $copia->preguntas()->create(array_merge($vinculo->only(['puntos_maximos', 'orden']), [
                'aula_pregunta_version_id' => $nueva->id,
                'aula_evaluacion_estimulo_id' => $estimulos[$vinculo->aula_evaluacion_estimulo_id] ?? null,
            ]));
        }
    }

    private function fechas($modelo, array $campos, int $dias): array
    {
        $fechas = [];
        foreach ($campos as $campo) {
            $fechas[$campo] = $modelo->{$campo}?->copy()->addDays($dias);
        }
        return $fechas;
    }

    private function copiarArchivo(?AulaArchivo $original, AulaVirtual $destino, User $actor, array &$archivos): ?int
    {
        if (! $original) {
            return null;
        }
        if (isset($archivos[$original->id])) {
            return $archivos[$original->id]->id;
        }
        if ($original->disco !== 'local' || $original->estado !== 'disponible' || ! Str::startsWith($original->ruta_archivo, 'campus/') || Str::contains($original->ruta_archivo, ['..', '\\'])) {
            throw ValidationException::withMessages(['contenidos' => 'Un archivo del aula de origen no está disponible para importar.']);
        }
        $ruta = Storage::disk('local')->path($original->ruta_archivo);
        $hash = is_file($ruta) ? hash_file('sha256', $ruta) : false;
        if (! $hash || ($original->sha256 && ! hash_equals($original->sha256, $hash))) {
            throw ValidationException::withMessages(['contenidos' => 'Un archivo del aula de origen falta o no conserva su integridad.']);
        }
        $archivo = new UploadedFile($ruta, $original->nombre_original, $original->mime_type, null, true);
        $archivos[$original->id] = $this->archivos->guardarDetectado($archivo, $destino, $actor, 'importados');
        return $archivos[$original->id]->id;
    }
}
