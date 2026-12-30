<?php

namespace App\Http\Controllers\Campus;

use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;
use App\Services\Campus\Excepciones\ConsultarExcepcionesCampusService;

use App\Http\Controllers\Controller;
use App\Models\AulaBloqueCalificacion;
use App\Models\AulaEvaluacion;
use App\Models\AulaEvaluacionIntento;
use App\Models\AulaEvaluacionIntentoPregunta;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Evaluaciones\GestionarEvaluacionesCampusService;
use App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EvaluacionCampusController extends Controller
{
    public function index(Request $request, AulaVirtual $aulaVirtual, AutorizarAulaVirtualService $autorizacion): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $consulta = AulaEvaluacion::query()
            ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aulaVirtual->id))
            ->with(['actividad.contenido.seccion', 'preguntas'])
            ->orderByDesc('id');
        if (! $esDocente) {
            $consulta->whereHas('actividad.contenido', fn ($query) => $query->where('estado', 'publicado'))
                ->whereHas('actividad.contenido.seccion', fn ($query) => $query->where('estado', 'publicada'));
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.evaluaciones.index', [
            'aula' => $aulaVirtual,
            'evaluaciones' => $consulta->get(),
            'esDocente' => $esDocente,
            'puedeGestionar' => Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, GestionarEvaluacionesCampusService $servicio): RedirectResponse|JsonResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $this->leerConstructorMultipart($request);
        $evaluacion = $request->has('preguntas')
            ? $this->guardarConstructor($request, $aulaVirtual, $aulaSeccion, $user, $servicio)
            : $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarEvaluacion($request, $aulaVirtual));

        if ($request->has('preguntas') && $request->expectsJson()) {
            return response()->json(['url' => route('campus.aulas.evaluaciones.show', [$aulaVirtual, $evaluacion])]);
        }
        return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $evaluacion])->with('success', 'La evaluación fue creada como borrador.');
    }

    public function update(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse|JsonResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $this->leerConstructorMultipart($request);
        if ($request->has('preguntas')) {
            $this->guardarConstructor($request, $aulaVirtual, $aulaSeccion, $user, $servicio, $aulaEvaluacion);
            if ($request->expectsJson()) {
                return response()->json(['url' => route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])]);
            }
        } else {
            $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarEvaluacion($request, $aulaVirtual), $aulaEvaluacion);
        }

        return back()->with('success', 'La configuración fue actualizada.');
    }

    public function crear(Request $request, AulaVirtual $aulaVirtual): View
    {
        $this->autorizarGestion($request, $aulaVirtual);
        return $this->constructor($aulaVirtual, null);
    }

    private function constructor(AulaVirtual $aula, ?AulaEvaluacion $evaluacion, ?array $panelExcepciones = null): View
    {
        $this->cargarAula($aula);
        $evaluacion?->load(['actividad.contenido', 'preguntas.preguntaVersion.opciones', 'preguntas.preguntaVersion.respuestasAceptadas', 'preguntas.preguntaVersion.archivos.archivo']);
        $soloConfiguracion = $evaluacion?->preguntas->contains(fn ($item) => $item->aula_evaluacion_estimulo_id
            || $item->preguntaVersion->congelada_at
            || $item->preguntaVersion->url_externa
            || $item->preguntaVersion->opciones->contains(fn ($opcion) => $opcion->archivo_id)) ?? false;
        if ($soloConfiguracion) {
            $evaluacion->loadMissing(['preguntas.estimulo.archivos.archivo', 'preguntas.preguntaVersion.opciones.archivo']);
        }
        $preguntas = $evaluacion?->preguntas->sortBy('orden')->values()->map(function ($item) use ($aula, $evaluacion) {
            $version = $item->preguntaVersion;
            return [
                'id' => $item->id, 'tipo' => $version->tipo, 'enunciado' => $version->enunciado,
                'modo_calificacion' => $version->modo_calificacion, 'puntos_maximos' => $item->puntos_maximos,
                'distingue_mayusculas' => $version->distingue_mayusculas,
                'opciones' => $version->opciones->sortBy('orden')->map(fn ($opcion) => ['texto' => $opcion->texto, 'es_correcta' => (bool) $opcion->getRawOriginal('es_correcta')])->values(),
                'respuestas_aceptadas' => $version->respuestasAceptadas->pluck('respuesta'),
                'archivos' => $version->archivos->sortBy('orden')->map(fn ($vinculo) => [
                    'id' => $vinculo->id,
                    'nombre' => $vinculo->archivo->nombre_original,
                    'mime' => $vinculo->archivo->mime_type,
                    'url' => route('campus.aulas.evaluaciones.apoyo', [$aula, $evaluacion, $item, 'pregunta', $vinculo->id]),
                ])->values(),
            ];
        }) ?? collect();
        return view('campus.aulas.evaluaciones.constructor', [
            'aula' => $aula, 'evaluacion' => $evaluacion, 'preguntas' => $preguntas,
            'secciones' => $aula->secciones()->orderBy('orden')->get(),
            'bloques' => AulaBloqueCalificacion::query()->where('aula_virtual_id', $aula->id)->orderBy('orden')->get(),
            'revision' => $evaluacion ? app(GestionarEvaluacionesCampusService::class)->revisionConstructor($evaluacion) : null,
            'panelExcepciones' => $panelExcepciones,
            'soloConfiguracion' => $soloConfiguracion,
        ]);
    }

    private function leerConstructorMultipart(Request $request): void
    {
        if (! $request->has('constructor')) {
            return;
        }
        $contenido = $request->input('constructor');
        $datos = is_string($contenido) ? json_decode($contenido, true) : null;
        if (! is_array($datos) || ! array_key_exists('preguntas', $datos)) {
            throw ValidationException::withMessages(['preguntas' => 'No se pudo leer el borrador.']);
        }
        $request->merge($datos);
    }

    private function guardarConstructor(Request $request, AulaVirtual $aula, AulaSeccion $seccion, \App\Models\User $user, GestionarEvaluacionesCampusService $servicio, ?AulaEvaluacion $evaluacion = null): AulaEvaluacion
    {
        $datos = $request->validate([
            'revision' => ['nullable', 'string', 'size:64'],
            'preguntas' => ['present', 'array'],
            'preguntas.*.id' => ['nullable', 'integer', 'distinct'],
            'preguntas.*.tipo' => ['required', Rule::in(['seleccion_unica', 'seleccion_multiple', 'verdadero_falso', 'respuesta_corta', 'respuesta_abierta', 'entrega_archivo'])],
            'preguntas.*.enunciado' => ['required', 'string', 'max:60000'],
            'preguntas.*.modo_calificacion' => ['required', Rule::in(['automatica', 'manual'])],
            'preguntas.*.puntos_maximos' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'preguntas.*.distingue_mayusculas' => ['nullable', 'boolean'],
            'preguntas.*.opciones' => ['nullable', 'array', 'max:20'],
            'preguntas.*.opciones.*.texto' => ['required', 'string', 'max:5000'],
            'preguntas.*.opciones.*.es_correcta' => ['required', 'boolean'],
            'preguntas.*.respuestas_aceptadas' => ['nullable', 'array', 'max:20'],
            'preguntas.*.respuestas_aceptadas.*' => ['required', 'string', 'max:500'],
            'preguntas.*.archivos' => ['sometimes', 'array'],
            'preguntas.*.archivos.*' => ['integer', 'min:1'],
            'preguntas.*.cantidad_nuevos' => ['sometimes', 'integer', 'min:0'],
            'archivos_nuevos' => ['nullable', 'array'],
            'archivos_nuevos.*' => ['array'],
            'archivos_nuevos.*.*' => ['required', 'file', 'max:51200'],
        ]);
        foreach ($datos['preguntas'] as &$pregunta) {
            if (! in_array($pregunta['tipo'], ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'], true)) {
                $pregunta['opciones'] = [];
            }
            if ($pregunta['tipo'] !== 'respuesta_corta' || $pregunta['modo_calificacion'] !== 'automatica') {
                $pregunta['respuestas_aceptadas'] = [];
                $pregunta['distingue_mayusculas'] = false;
            }
        }
        unset($pregunta);
        foreach ($datos['preguntas'] as $indice => $pregunta) {
            if (isset($pregunta['cantidad_nuevos']) && (int) $pregunta['cantidad_nuevos'] !== count($request->file("archivos_nuevos.{$indice}", []))) {
                throw ValidationException::withMessages(["preguntas.{$indice}.archivos" => 'No llegaron todos los archivos seleccionados. Revisa el tamaño o la cantidad y vuelve a guardar.']);
            }
        }
        $request->merge(['puntos_maximos' => max(0.01, round(collect($datos['preguntas'])->sum('puntos_maximos'), 2))]);
        $configuracion = $this->validarEvaluacion($request, $aula);
        if ($evaluacion) {
            $this->asegurarEvaluacion($aula, $evaluacion);
            if ($evaluacion->congelada_at) {
                throw ValidationException::withMessages(['evaluacion' => 'Esta evaluación está congelada.']);
            }
        }
        $archivos = app(GestionarArchivoPrivadoCampusService::class);
        $nuevos = [];
        try {
            foreach ($request->file('archivos_nuevos', []) as $indice => $cargas) {
                if (! array_key_exists($indice, $datos['preguntas'])) {
                    throw ValidationException::withMessages(['preguntas' => 'El archivo no corresponde a una pregunta.']);
                }
                foreach ($cargas as $carga) {
                    try {
                        $nuevos[$indice][] = $archivos->guardarDetectado($carga, $aula, $user, 'evaluaciones');
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages(["preguntas.{$indice}.archivos" => $exception->errors()['archivo'] ?? [$exception->getMessage()]]);
                    }
                }
            }
            return $servicio->guardarConstructor($aula, $seccion, $user, $configuracion, $datos['preguntas'], $evaluacion, $datos['revision'] ?? null, $nuevos);
        } catch (\Throwable $exception) {
            foreach ($nuevos as $cargas) {
                foreach ($cargas as $archivo) {
                    $archivos->eliminarSiHuerfano($archivo);
                }
            }
            throw $exception;
        }
    }

    public function show(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        $panelExcepciones = $esDocente
            ? app(ConsultarExcepcionesCampusService::class)->panel($request, $aulaVirtual, $aulaEvaluacion, Gate::forUser($user)->allows('manageSections', $aulaVirtual)) : null;
        if ($esDocente && Gate::forUser($user)->allows('manageSections', $aulaVirtual) && !$aulaEvaluacion->congelada_at) {
            return $this->constructor($aulaVirtual, $aulaEvaluacion, $panelExcepciones);
        }
        $aulaEvaluacion->load(['actividad.contenido.seccion', 'actividad.bloqueCalificacion', 'preguntas.preguntaVersion.opciones', 'intentos.matricula.estudiante.persona', 'intentos.preguntas.evaluacionPregunta']);
        if (! $esDocente) {
            abort_unless($aulaEvaluacion->actividad->contenido->estado === 'publicado' && $aulaEvaluacion->actividad->contenido->seccion->estado === 'publicada', 403);
            $matricula = $this->matricula($resolver, $user, $aulaVirtual);
            $intentos = $aulaEvaluacion->intentos->where('matricula_id', $matricula->id);
            $condiciones = CondicionesIndividualesCampusService::evaluacion($aulaEvaluacion, $aulaEvaluacion->excepciones()->where('matricula_id', $matricula->id)
                ->whereNull('revocado_at')->get(), $aulaVirtual);
            $intentosPermitidos = $condiciones['intentos'];
            $intentosDisponibles = $intentosPermitidos === null
                ? null
                : max(0, $intentosPermitidos - $intentos->count());
            $disponibleDesde = $condiciones['desde'];
            $cierreAt = $condiciones['cierre_efectivo'];
            $cierreResultados = $cierreAt;
            $resultadosDisponibles = $aulaEvaluacion->modo_resultados === 'inmediato'
                || $aulaEvaluacion->resultados_liberados_at !== null
                || ($aulaEvaluacion->modo_resultados === 'despues_cierre' && $cierreResultados?->isPast());
            $puedeIniciar = $aulaVirtual->estado === 'activa'
                && (! $disponibleDesde || now()->gte($disponibleDesde))
                && (! $cierreAt || now()->lt($cierreAt))
                && ($intentosDisponibles === null || $intentosDisponibles > 0);
        } else {
            $matricula = null;
            $aulaEvaluacion->load(['preguntas.preguntaVersion.archivos.archivo', 'preguntas.estimulo.archivos.archivo', 'intentos.preguntas.archivos.archivo']);
            $intentos = $aulaEvaluacion->intentos;
            $intentosPermitidos = $intentosDisponibles = null;
            $condiciones = CondicionesIndividualesCampusService::evaluacion($aulaEvaluacion, [], $aulaVirtual);
            $disponibleDesde = $aulaEvaluacion->disponible_desde;
            $cierreAt = $aulaEvaluacion->cierre_at;
            $resultadosDisponibles = false;
            $puedeIniciar = false;
        }
        $filtroRevision = $esDocente && $request->query('revision') === 'pendientes' ? 'pendientes' : 'todos';
        $cola = $esDocente ? $intentos->where('estado', 'enviado')
            ->filter(fn ($intento) => $intento->preguntas->containsStrict('puntos_obtenidos', null))
            ->sortByDesc('id')->values() : collect();
        if ($filtroRevision === 'pendientes') {
            $intentos = $cola;
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.evaluaciones.show', [
            'aula' => $aulaVirtual, 'evaluacion' => $aulaEvaluacion, 'esDocente' => $esDocente,
            'matricula' => $matricula, 'intentos' => $intentos,
            'filtroRevision' => $filtroRevision, 'cola' => $cola,
            'intentosPermitidos' => $intentosPermitidos, 'intentosDisponibles' => $intentosDisponibles,
            'disponibleDesde' => $disponibleDesde, 'cierreAt' => $cierreAt, 'puedeIniciar' => $puedeIniciar,
            'resultadosDisponibles' => $resultadosDisponibles,
            'condiciones' => $condiciones, 'panelExcepciones' => $panelExcepciones,
            'puedeGestionar' => $esDocente && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function agregarPregunta(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['seleccion_unica', 'seleccion_multiple', 'verdadero_falso', 'respuesta_corta', 'respuesta_abierta', 'entrega_archivo'])],
            'enunciado' => ['required', 'string', 'max:60000'],
            'modo_calificacion' => ['required', Rule::in(['automatica', 'manual'])],
            'distingue_mayusculas' => ['nullable', 'boolean'],
            'puntos_maximos' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'opciones' => ['nullable', 'array', 'max:20'],
            'opciones.*.texto' => ['nullable', 'string', 'max:5000'],
            'opciones.*.es_correcta' => ['nullable', 'boolean'],
            'respuestas_aceptadas' => ['nullable', 'array', 'max:20'],
            'respuestas_aceptadas.*' => ['nullable', 'string', 'max:500'],
        ]);
        $servicio->agregarPregunta($aulaVirtual, $aulaEvaluacion, $user, $datos);

        return back()->with('success', 'La pregunta fue agregada.');
    }

    public function estado(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])], 'revision' => ['nullable', 'string', 'size:64']]);
        $datos['estado'] === 'publicado' ? $servicio->publicar($aulaVirtual, $aulaEvaluacion, $datos['revision'] ?? null) : $servicio->ocultar($aulaVirtual, $aulaEvaluacion);

        return back()->with('success', 'La visibilidad de la evaluación fue actualizada.');
    }

    public function liberarResultados(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manage');
        $servicio->liberarResultados($aulaVirtual, $aulaEvaluacion, $user);

        return back()->with('success', 'Los resultados quedaron disponibles para los estudiantes.');
    }

    public function iniciar(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, ResolverActorCampusService $resolver, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $this->matricula($resolver, $user, $aulaVirtual);
        $intento = $servicio->iniciar($aulaVirtual, $aulaEvaluacion, $matricula);

        return redirect()->route('campus.aulas.evaluaciones.intento', [$aulaVirtual, $aulaEvaluacion, $intento]);
    }

    public function intento(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntento $aulaIntento, ResolverActorCampusService $resolver, GestionarEvaluacionesCampusService $servicio): View|RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $this->matricula($resolver, $user, $aulaVirtual);
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        abort_unless((int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id && (int) $aulaIntento->matricula_id === (int) $matricula->id, 403);
        if ($aulaIntento->estado !== 'en_curso') {
            return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])
                ->with('success', 'Este intento ya fue entregado.');
        }
        if ($aulaIntento->estado === 'en_curso' && now()->gte($aulaIntento->vence_at)) {
            $servicio->finalizar($aulaIntento, 'tiempo');
            return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])->with('success', 'El intento finalizó al cumplirse el tiempo.');
        }
        $aulaIntento->load(['preguntas' => fn ($query) => $query->orderBy('orden'), 'preguntas.evaluacionPregunta.preguntaVersion.archivos.archivo', 'preguntas.evaluacionPregunta.estimulo.archivos.archivo', 'preguntas.archivos.archivo', 'preguntas.opciones' => fn ($query) => $query->orderBy('orden'), 'preguntas.opciones.preguntaOpcion']);
        $totalPreguntas = $aulaIntento->preguntas->count();
        $preguntasRespondidas = $aulaIntento->preguntas->whereNotNull('respondida_at')->count();
        if ($aulaEvaluacion->navegacion === 'secuencial' && $aulaIntento->estado === 'en_curso') {
            $aulaIntento->setRelation('preguntas', $aulaIntento->preguntas->where('orden', $aulaIntento->orden_actual)->values());
        }
        $aulaEvaluacion->load('actividad.contenido.seccion');
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.evaluaciones.intento', [
            'aula' => $aulaVirtual, 'evaluacion' => $aulaEvaluacion, 'intento' => $aulaIntento,
            'totalPreguntas' => $totalPreguntas, 'preguntasRespondidas' => $preguntasRespondidas,
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function guardarRespuesta(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntento $aulaIntento, AulaEvaluacionIntentoPregunta $aulaPreguntaIntento, ResolverActorCampusService $resolver, GestionarEvaluacionesCampusService $servicio): RedirectResponse|JsonResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $this->matricula($resolver, $user, $aulaVirtual);
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        abort_unless((int) $aulaIntento->matricula_id === (int) $matricula->id && (int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id, 403);
        abort_unless((int) $aulaPreguntaIntento->aula_evaluacion_intento_id === (int) $aulaIntento->id, 404);
        $datos = $request->validate(['revision_respuesta' => ['required', 'integer', 'min:0'], 'respuesta_texto' => ['nullable', 'string', 'max:60000'], 'opciones' => ['nullable', 'array'], 'opciones.*' => ['integer'], 'archivo' => ['nullable', 'file', 'max:51200']]);
        $archivo = null;
        $archivos = app(GestionarArchivoPrivadoCampusService::class);
        if ($request->hasFile('archivo')) {
            if ($aulaPreguntaIntento->evaluacionPregunta->preguntaVersion->tipo !== 'entrega_archivo') {
                throw ValidationException::withMessages(['archivo' => 'Esta pregunta no admite archivos como respuesta.']);
            }
            $archivo = $archivos->guardarDetectado($request->file('archivo'), $aulaVirtual, $user, 'respuestas-evaluacion');
        }
        try {
            $respuesta = $servicio->guardarRespuesta($aulaIntento, $aulaPreguntaIntento, $datos['revision_respuesta'], $datos['respuesta_texto'] ?? null, $datos['opciones'] ?? [], $archivo);
        } catch (\Throwable $exception) {
            if ($archivo) {
                $archivos->eliminarSiHuerfano($archivo);
            }
            throw $exception;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'guardada' => true,
                'respondida' => $respuesta->respondida_at !== null,
                'revision_respuesta' => $respuesta->revision_respuesta,
                'guardada_at' => $respuesta->guardada_at?->toIso8601String(),
                'orden_actual' => $aulaIntento->fresh()->orden_actual,
                'archivos' => $respuesta->archivos->map(fn ($vinculo) => [
                    'nombre' => $vinculo->archivo->nombre_original,
                    'url' => route('campus.aulas.evaluaciones.evidencia', [$aulaVirtual, $aulaEvaluacion, $aulaIntento, $vinculo]),
                ])->values(),
            ]);
        }

        return back()->with('success', 'Respuesta guardada.');
    }

    public function finalizar(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntento $aulaIntento, ResolverActorCampusService $resolver, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $this->matricula($resolver, $user, $aulaVirtual);
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        abort_unless((int) $aulaIntento->matricula_id === (int) $matricula->id && (int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id, 403);
        $servicio->finalizar($aulaIntento);

        return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])->with('success', 'La evaluación fue enviada.');
    }

    public function calificar(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntentoPregunta $aulaPreguntaIntento, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manage');
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        abort_unless($aulaPreguntaIntento->intento()->where('aula_evaluacion_id', $aulaEvaluacion->id)->exists(), 404);
        $datos = $request->validate(['puntos_obtenidos' => ['required', 'numeric', 'min:0'], 'retroalimentacion' => ['nullable', 'string', 'max:16000'], 'motivo' => ['required', 'string', 'max:2000']]);
        $servicio->calificarManual($aulaPreguntaIntento, $user, (float) $datos['puntos_obtenidos'], $datos['retroalimentacion'] ?? null, $datos['motivo']);

        $actual = $aulaPreguntaIntento->aula_evaluacion_intento_id;
        $pendientes = $aulaEvaluacion->intentos()->where('estado', 'enviado')
            ->whereHas('preguntas', fn ($query) => $query->whereNull('puntos_obtenidos'))
            ->orderByDesc('id')->pluck('id');
        // Se termina primero el intento abierto. Al alcanzar el final se vuelve al inicio.
        $destino = $pendientes->contains($actual) ? $actual
            : ($pendientes->first(fn ($id) => $id < $actual) ?? $pendientes->first());

        return redirect()->route('campus.aulas.evaluaciones.show', [
            $aulaVirtual, $aulaEvaluacion, ...$request->only(['revision', 'buscar_excepcion', 'matricula_excepcion', 'editar_excepcion']),
        ])->withFragment($destino ? 'revision-'.$destino : 'attempts-title')
            ->with('success', $destino ? 'Revisión guardada.' : 'Revisión guardada. No quedan intentos pendientes.');
    }

    private function validarEvaluacion(Request $request, AulaVirtual $aula): array
    {
        return $request->validate([
            'titulo' => ['required', 'string', 'max:200'], 'descripcion' => ['nullable', 'string', 'max:60000'],
            'categoria' => ['required', Rule::in(['examen', 'quiz', 'prueba', 'recuperacion', 'reposicion'])],
            'puntos_maximos' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'aula_bloque_calificacion_id' => ['nullable', Rule::exists('aula_bloques_calificacion', 'id')->where('aula_virtual_id', $aula->id)],
            'disponible_desde' => ['nullable', 'date'], 'cierre_at' => ['nullable', 'date', 'after:disponible_desde'],
            'duracion_minutos' => ['nullable', 'integer', 'min:1', 'max:1440'], 'intentos_maximos' => ['required', 'integer', 'min:1', 'max:20'],
            'metodo_calificacion_intentos' => ['required', Rule::in(['mejor', 'primero', 'ultimo', 'promedio'])],
            'barajar_preguntas' => ['nullable', 'boolean'], 'barajar_opciones' => ['nullable', 'boolean'],
            'navegacion' => ['required', Rule::in(['libre', 'secuencial'])], 'modo_resultados' => ['required', Rule::in(['inmediato', 'despues_cierre', 'manual'])],
        ]);
    }

    private function matricula(ResolverActorCampusService $resolver, $user, AulaVirtual $aula): Matricula
    {
        $estudiante = $resolver->estudiante($user);
        abort_unless($estudiante, 403);
        return Matricula::query()->where('grupo_id', $aula->grupo_id)->where('estudiante_id', $estudiante->id)->whereIn('estado', ['activa', 'finalizada'])->firstOrFail();
    }

    private function autorizarVista(Request $request, AulaVirtual $aula): \App\Models\User
    {
        $user = $request->user('campus'); abort_unless($user, 403); Gate::forUser($user)->authorize('view', $aula); return $user;
    }

    private function autorizarGestion(Request $request, AulaVirtual $aula, string $habilidad = 'manageSections'): \App\Models\User
    {
        $user = $request->user('campus'); abort_unless($user, 403); Gate::forUser($user)->authorize($habilidad, $aula); return $user;
    }

    private function asegurarEvaluacion(AulaVirtual $aula, AulaEvaluacion $evaluacion): void
    {
        abort_unless($evaluacion->actividad()->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->exists(), 404);
    }

    private function cargarAula(AulaVirtual $aula): void
    {
        $aula->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);
    }
}
