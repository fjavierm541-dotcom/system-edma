<?php

namespace App\Http\Controllers\Campus;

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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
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
            'secciones' => $esDocente ? $aulaVirtual->secciones()->orderBy('orden')->get() : collect(),
            'bloques' => $esDocente ? AulaBloqueCalificacion::query()->where('aula_virtual_id', $aulaVirtual->id)->orderBy('orden')->get() : collect(),
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $evaluacion = $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarEvaluacion($request, $aulaVirtual));

        return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $evaluacion])->with('success', 'La evaluación fue creada como borrador.');
    }

    public function update(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarEvaluacion($request, $aulaVirtual), $aulaEvaluacion);

        return back()->with('success', 'La configuración fue actualizada.');
    }

    public function show(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $this->asegurarEvaluacion($aulaVirtual, $aulaEvaluacion);
        $aulaEvaluacion->load(['actividad.contenido.seccion', 'actividad.bloqueCalificacion', 'preguntas.preguntaVersion.opciones', 'intentos.matricula.estudiante.persona', 'intentos.preguntas.evaluacionPregunta']);
        if (! $esDocente) {
            abort_unless($aulaEvaluacion->actividad->contenido->estado === 'publicado' && $aulaEvaluacion->actividad->contenido->seccion->estado === 'publicada', 403);
            $matricula = $this->matricula($resolver, $user, $aulaVirtual);
            $intentos = $aulaEvaluacion->intentos->where('matricula_id', $matricula->id);
            $excepcion = $aulaEvaluacion->excepciones()->where('matricula_id', $matricula->id)
                ->whereNull('revocado_at')->latest('autorizado_at')->first();
            $intentosPermitidos = $aulaEvaluacion->intentos_maximos === null
                ? null
                : $aulaEvaluacion->intentos_maximos + (int) ($excepcion?->intentos_adicionales ?? 0);
            $intentosDisponibles = $intentosPermitidos === null
                ? null
                : max(0, $intentosPermitidos - $intentos->count());
            $disponibleDesde = $excepcion?->disponible_desde_autorizado ?? $aulaEvaluacion->disponible_desde;
            $cierreAt = $excepcion?->cierre_autorizado ?? $aulaEvaluacion->cierre_at;
            $cierreResultados = $cierreAt ?? $aulaVirtual->grupoHistorico?->fecha_fin?->copy()->endOfDay();
            $resultadosDisponibles = $aulaEvaluacion->modo_resultados === 'inmediato'
                || $aulaEvaluacion->resultados_liberados_at !== null
                || ($aulaEvaluacion->modo_resultados === 'despues_cierre' && $cierreResultados?->isPast());
            $puedeIniciar = $aulaVirtual->estado === 'activa'
                && (! $disponibleDesde || now()->gte($disponibleDesde))
                && (! $cierreAt || now()->lt($cierreAt))
                && ($intentosDisponibles === null || $intentosDisponibles > 0);
        } else {
            $matricula = null;
            $intentos = $aulaEvaluacion->intentos;
            $intentosPermitidos = $intentosDisponibles = null;
            $disponibleDesde = $aulaEvaluacion->disponible_desde;
            $cierreAt = $aulaEvaluacion->cierre_at;
            $resultadosDisponibles = false;
            $puedeIniciar = false;
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.evaluaciones.show', [
            'aula' => $aulaVirtual, 'evaluacion' => $aulaEvaluacion, 'esDocente' => $esDocente,
            'matricula' => $matricula, 'intentos' => $intentos,
            'intentosPermitidos' => $intentosPermitidos, 'intentosDisponibles' => $intentosDisponibles,
            'disponibleDesde' => $disponibleDesde, 'cierreAt' => $cierreAt, 'puedeIniciar' => $puedeIniciar,
            'resultadosDisponibles' => $resultadosDisponibles,
            'puedeGestionar' => $esDocente && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function agregarPregunta(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(['seleccion_unica', 'seleccion_multiple', 'verdadero_falso', 'respuesta_corta', 'respuesta_abierta'])],
            'enunciado' => ['required', 'string', 'max:60000'],
            'modo_calificacion' => ['required', Rule::in(['automatica', 'manual'])],
            'distingue_mayusculas' => ['nullable', 'boolean'],
            'puntos_maximos' => ['required', 'numeric', 'gt:0'],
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
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $datos['estado'] === 'publicado' ? $servicio->publicar($aulaVirtual, $aulaEvaluacion) : $servicio->ocultar($aulaVirtual, $aulaEvaluacion);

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
        abort_unless((int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id && (int) $aulaIntento->matricula_id === (int) $matricula->id, 403);
        if ($aulaIntento->estado !== 'en_curso') {
            return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])
                ->with('success', 'Este intento ya fue entregado.');
        }
        if ($aulaIntento->estado === 'en_curso' && now()->gte($aulaIntento->vence_at)) {
            $servicio->finalizar($aulaIntento, 'tiempo');
            return redirect()->route('campus.aulas.evaluaciones.show', [$aulaVirtual, $aulaEvaluacion])->with('success', 'El intento finalizó al cumplirse el tiempo.');
        }
        $aulaIntento->load(['preguntas' => fn ($query) => $query->orderBy('orden'), 'preguntas.evaluacionPregunta.preguntaVersion', 'preguntas.opciones' => fn ($query) => $query->orderBy('orden'), 'preguntas.opciones.preguntaOpcion']);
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
        abort_unless((int) $aulaIntento->matricula_id === (int) $matricula->id && (int) $aulaIntento->aula_evaluacion_id === (int) $aulaEvaluacion->id, 403);
        $datos = $request->validate(['revision_respuesta' => ['required', 'integer', 'min:0'], 'respuesta_texto' => ['nullable', 'string', 'max:60000'], 'opciones' => ['nullable', 'array'], 'opciones.*' => ['integer']]);
        $respuesta = $servicio->guardarRespuesta($aulaIntento, $aulaPreguntaIntento, $datos['revision_respuesta'], $datos['respuesta_texto'] ?? null, $datos['opciones'] ?? []);

        if ($request->expectsJson()) {
            return response()->json([
                'guardada' => true,
                'respondida' => $respuesta->respondida_at !== null,
                'revision_respuesta' => $respuesta->revision_respuesta,
                'guardada_at' => $respuesta->guardada_at?->toIso8601String(),
                'orden_actual' => $aulaIntento->fresh()->orden_actual,
            ]);
        }

        return back()->with('success', 'Respuesta guardada.');
    }

    public function finalizar(Request $request, AulaVirtual $aulaVirtual, AulaEvaluacion $aulaEvaluacion, AulaEvaluacionIntento $aulaIntento, ResolverActorCampusService $resolver, GestionarEvaluacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $this->matricula($resolver, $user, $aulaVirtual);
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

        return back()->with('success', 'La respuesta fue calificada.');
    }

    private function validarEvaluacion(Request $request, AulaVirtual $aula): array
    {
        return $request->validate([
            'titulo' => ['required', 'string', 'max:200'], 'descripcion' => ['nullable', 'string', 'max:60000'],
            'categoria' => ['required', Rule::in(['examen', 'quiz', 'prueba', 'recuperacion', 'reposicion'])],
            'puntos_maximos' => ['required', 'numeric', 'gt:0'],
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
