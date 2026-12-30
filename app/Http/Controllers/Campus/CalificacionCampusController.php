<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaActividad;
use App\Models\AulaBloqueCalificacion;
use App\Models\AulaCalificacion;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Calificaciones\GestionarCalificacionesCampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CalificacionCampusController extends Controller
{
    public function index(
        Request $request,
        AulaVirtual $aulaVirtual,
        AutorizarAulaVirtualService $autorizacion,
        ResolverActorCampusService $resolver
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('view', $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $this->cargarAula($aulaVirtual);

        $consultaActividades = AulaActividad::query()
            ->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aulaVirtual->id))
            ->with(['contenido.seccion', 'bloqueCalificacion'])
            ->orderBy('id');

        if (! $esDocente) {
            $consultaActividades->whereHas('contenido', fn ($query) => $query->where('estado', 'publicado'));
        }

        $actividades = $consultaActividades->get();
        $matriculas = collect();
        $calificaciones = collect();

        if ($esDocente) {
            $actividadIds = $actividades->pluck('id');
            $matriculas = Matricula::withTrashed()
                ->where('grupo_id', $aulaVirtual->grupo_id)
                ->where(function ($query) use ($actividadIds): void {
                    $query
                        ->whereIn('estado', ['activa', 'finalizada'])
                        ->orWhereHas(
                            'calificacionesAula',
                            fn ($calificaciones) => $calificaciones->whereIn('aula_actividad_id', $actividadIds)
                        )
                        ->orWhereHas(
                            'entregasTareas.tarea',
                            fn ($tareas) => $tareas->whereIn('aula_actividad_id', $actividadIds)
                        );
                })
                ->with('estudiante.persona')
                ->orderBy('id')
                ->get();
            $calificaciones = AulaCalificacion::query()
                ->withMax('historial as ultima_revision', 'id')
                ->whereIn('aula_actividad_id', $actividades->pluck('id'))
                ->get()
                ->keyBy(fn (AulaCalificacion $nota) => $nota->aula_actividad_id.'-'.$nota->matricula_id);
        } elseif ($estudiante = $resolver->estudiante($user)) {
            $matricula = Matricula::query()
                ->where('grupo_id', $aulaVirtual->grupo_id)
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('estado', ['activa', 'finalizada'])
                ->first();
            if ($matricula) {
                $matriculas = collect([$matricula]);
                $calificaciones = AulaCalificacion::query()
                    ->whereIn('aula_actividad_id', $actividades->pluck('id'))
                    ->where('matricula_id', $matricula->id)
                    ->whereNotNull('publicada_at')
                    ->get()
                    ->keyBy(fn (AulaCalificacion $nota) => $nota->aula_actividad_id.'-'.$nota->matricula_id);
            }
        }

        return view('campus.aulas.calificaciones', [
            'aula' => $aulaVirtual,
            'actividades' => $actividades,
            'bloques' => AulaBloqueCalificacion::query()->where('aula_virtual_id', $aulaVirtual->id)->orderBy('orden')->get(),
            'matriculas' => $matriculas,
            'calificaciones' => $calificaciones,
            'esDocente' => $esDocente,
            'puedeGestionar' => Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'puedeCalificar' => in_array($aulaVirtual->estado, ['activa', 'cerrada'], true) && Gate::forUser($user)->allows('manage', $aulaVirtual),
            'secciones' => $esDocente ? $aulaVirtual->secciones()->orderBy('orden')->get() : collect(),
            'paginaAula' => 'calificaciones',
        ]);
    }

    public function storeBloque(Request $request, AulaVirtual $aulaVirtual, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $this->autorizar($request, $aulaVirtual, 'manageSections');
        $servicio->guardarBloque($aulaVirtual, $this->validarBloque($request, $aulaVirtual));

        return back()->with('success', 'El bloque de calificación fue creado.');
    }

    public function updateBloque(Request $request, AulaVirtual $aulaVirtual, AulaBloqueCalificacion $aulaBloque, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $this->autorizar($request, $aulaVirtual, 'manageSections');
        abort_unless((int) $aulaBloque->aula_virtual_id === (int) $aulaVirtual->id, 404);
        $servicio->guardarBloque(
            $aulaVirtual,
            $this->validarBloque($request, $aulaVirtual, $aulaBloque),
            $aulaBloque
        );

        return back()->with('success', 'El bloque fue actualizado.');
    }

    public function storeActividad(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, 'manageSections');
        $servicio->guardarActividad($aulaVirtual, $aulaSeccion, $user, $this->validarActividad($request, $aulaVirtual));

        return back()->with('success', 'La actividad fue creada como borrador.');
    }

    public function updateActividad(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, AulaActividad $aulaActividad, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, 'manageSections');
        $servicio->guardarActividad($aulaVirtual, $aulaSeccion, $user, $this->validarActividad($request, $aulaVirtual), $aulaActividad);

        return back()->with('success', 'La actividad fue actualizada.');
    }

    public function estadoActividad(Request $request, AulaVirtual $aulaVirtual, AulaActividad $aulaActividad, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $this->autorizar($request, $aulaVirtual, 'manageSections');
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $servicio->cambiarEstadoActividad($aulaVirtual, $aulaActividad, $datos['estado']);

        return back()->with('success', 'La visibilidad de la actividad fue actualizada.');
    }

    public function guardarLote(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaActividad $aulaActividad,
        GestionarCalificacionesCampusService $servicio
    ): JsonResponse {
        $user = $this->autorizar($request, $aulaVirtual, 'manage');
        $datos = $request->validate([
            'filas' => ['required', 'array', 'min:1'],
            'filas.*' => ['required', 'array:version,estado,puntos_obtenidos,retroalimentacion,motivo'],
            'filas.*.version' => ['required', 'string', 'size:64'],
            'filas.*.estado' => ['required', Rule::in(['pendiente', 'calificada', 'no_entregada', 'exonerada'])],
            'filas.*.puntos_obtenidos' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'required_if:filas.*.estado,calificada'],
            'filas.*.retroalimentacion' => ['nullable', 'string', 'max:16000'],
            'filas.*.motivo' => ['nullable', 'string', 'max:2000'],
        ], [
            'filas.*.puntos_obtenidos.required_if' => 'Escribe los puntos obtenidos.',
            'filas.*.puntos_obtenidos.numeric' => 'Escribe un valor numérico.',
            'filas.*.puntos_obtenidos.decimal' => 'Usa hasta dos decimales.',
            'filas.*.puntos_obtenidos.min' => 'Los puntos no pueden ser negativos.',
        ]);
        $filas = $datos['filas'];
        foreach (array_keys($filas) as $id) {
            abort_unless(is_int($id) && $id > 0, 422);
        }
        $guardadas = $servicio->guardarLote($aulaVirtual, $aulaActividad, $user, $filas);
        foreach ($guardadas as $id => $fila) {
            $guardadas[$id]['publicacion'] = route('campus.aulas.calificaciones.publicar', [$aulaVirtual, $fila['id']]);
        }

        return response()->json(compact('guardadas'));
    }

    public function guardarNota(Request $request, AulaVirtual $aulaVirtual, AulaActividad $aulaActividad, Matricula $matricula, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, 'manage');
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['pendiente', 'calificada', 'no_entregada', 'exonerada'])],
            'puntos_obtenidos' => ['nullable', 'numeric', 'min:0'],
            'retroalimentacion' => ['nullable', 'string', 'max:16000'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);
        $servicio->guardarCalificacion($aulaVirtual, $aulaActividad, $matricula, $user, $datos);

        return back()->with('success', 'La calificación interna fue guardada.');
    }

    public function publicarNota(Request $request, AulaVirtual $aulaVirtual, AulaCalificacion $aulaCalificacion, GestionarCalificacionesCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizar($request, $aulaVirtual, 'manage');
        $datos = $request->validate(['publicar' => ['required', 'boolean']]);
        $servicio->cambiarPublicacion($aulaVirtual, $aulaCalificacion, (bool) $datos['publicar'], $user);

        return back()->with('success', 'La publicación de la calificación fue actualizada.');
    }

    private function validarBloque(
        Request $request,
        AulaVirtual $aula,
        ?AulaBloqueCalificacion $bloque = null
    ): array {
        return $request->validate([
            'titulo' => [
                'required',
                'string',
                'max:150',
                Rule::unique('aula_bloques_calificacion', 'titulo')
                    ->where('aula_virtual_id', $aula->id)
                    ->ignore($bloque?->id),
            ],
            'descripcion' => ['nullable', 'string', 'max:16000'],
        ]);
    }

    private function validarActividad(Request $request, AulaVirtual $aula): array
    {
        return $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string', 'max:16000'],
            'categoria' => ['required', Rule::in(['exposicion', 'proyecto', 'participacion', 'asistencia', 'evaluacion_oral', 'practica', 'recuperacion', 'reposicion', 'otros'])],
            'categoria_otro' => ['nullable', 'required_if:categoria,otros', 'string', 'max:100'],
            'puntos_maximos' => ['required', 'numeric', 'gt:0'],
            'fecha_actividad' => ['nullable', 'date'],
            'aula_bloque_calificacion_id' => [
                'nullable',
                Rule::exists('aula_bloques_calificacion', 'id')->where('aula_virtual_id', $aula->id),
            ],
        ]);
    }

    private function autorizar(Request $request, AulaVirtual $aula, string $habilidad): \App\Models\User
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize($habilidad, $aula);

        return $user;
    }

    private function cargarAula(AulaVirtual $aula): void
    {
        $aula->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);
    }
}
