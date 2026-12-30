<?php

namespace App\Http\Controllers\Campus;

use App\Services\Campus\Excepciones\CondicionesIndividualesCampusService;
use App\Services\Campus\Excepciones\ConsultarExcepcionesCampusService;

use App\Http\Controllers\Controller;
use App\Models\AulaBloqueCalificacion;
use App\Models\AulaSeccion;
use App\Services\Campus\Asignaciones\ObtenerAsignacionesCampusService;
use App\Services\Campus\Tareas\DisponibilidadEntrega;
use App\Models\AulaTarea;
use App\Models\AulaTareaEntregaArchivo;
use App\Models\AulaTareaEntregaVersion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Tareas\GestionarTareasCampusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TareaCampusController extends Controller
{
    public function index(
        Request $request,
        AulaVirtual $aulaVirtual,
        AutorizarAulaVirtualService $autorizacion,
        ObtenerAsignacionesCampusService $servicio
    ): View {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $this->cargarAula($aulaVirtual);
        $request->validate(['tipo' => ['nullable', Rule::in(['tarea', 'evaluacion', 'examen', 'quiz'])], 'estado' => ['nullable', 'string', 'max:30']]);
        $tipo = $request->query('tipo');
        $datos = $servicio->ejecutar($user, $aulaVirtual->id, $tipo);
        abort_unless($datos['es_docente'] === $esDocente, 403);
        $items = $datos['asignaciones'];
        $filtros = $items->mapWithKeys(function ($item) use ($esDocente) {
            if ($esDocente) {
                return [$item['estado'] => $item['estado'] === 'publicado' ? 'Publicada' : 'Borrador'];
            }
            return [$item['estado_visual']['clave'] => $item['estado_visual']['etiqueta']];
        });
        if ($filtros->has($request->query('estado', ''))) {
            $items = $items->where($esDocente ? 'estado' : 'estado_visual.clave', $request->query('estado'));
        }

        return view('campus.aulas.tareas.index', [
            'aula' => $aulaVirtual,
            'asignaciones' => $items,
            'filtros' => $filtros,
            'esDocente' => $esDocente,
            'puedeGestionar' => Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'secciones' => $esDocente ? $aulaVirtual->secciones()->orderBy('orden')->get() : collect(),
            'bloques' => $esDocente ? AulaBloqueCalificacion::query()->where('aula_virtual_id', $aulaVirtual->id)->orderBy('orden')->get() : collect(),
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function show(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaTarea $aulaTarea,
        AutorizarAulaVirtualService $autorizacion,
        ResolverActorCampusService $resolver
    ): View {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $this->asegurarTarea($aulaVirtual, $aulaTarea);
        $aulaTarea->load([
            'actividad.contenido.seccion', 'actividad.bloqueCalificacion', 'modalidades',
        ]);

        if ($esDocente) {
            $aulaTarea->load([
                'entregas' => fn ($query) => $query->whereHas('versiones', fn ($version) => $version->where('estado', 'enviada')),
                'entregas.matricula.estudiante.persona',
                'entregas.versiones' => fn ($query) => $query->where('estado', 'enviada'),
                'entregas.versiones.archivos.archivo', 'entregas.versiones.enlaces',
            ]);
        }
        $pendientes = $request->boolean('pendientes');
        $seleccion = filter_var($request->query('version'), FILTER_VALIDATE_INT) ?: 0;
        if ($pendientes || $request->has('version')) {
            abort_unless($esDocente, 403);
            if ($request->has('version')) {
                abort_unless($seleccion && $aulaTarea->entregas->contains(
                    fn ($entrega) => $entrega->versiones->where('estado', 'enviada')->contains('id', $seleccion)
                ), 404);
            }
        }

        if (! $esDocente) {
            abort_unless(
                $aulaTarea->actividad->contenido->estado === 'publicado'
                && $aulaTarea->actividad->contenido->seccion->estado === 'publicada',
                403
            );
            $estudiante = $resolver->estudiante($user);
            $matricula = $estudiante ? Matricula::query()
                ->where('grupo_id', $aulaVirtual->grupo_id)
                ->where('estudiante_id', $estudiante->id)
                ->whereIn('estado', ['activa', 'finalizada'])
                ->first() : null;
            abort_unless($matricula, 403);
            $entregas = $aulaTarea->entregas()->where('matricula_id', $matricula->id)
                ->with(['versiones.archivos.archivo', 'versiones.enlaces'])->get();
            $entrega = $entregas->first();
            $condiciones = CondicionesIndividualesCampusService::tarea($aulaTarea, $entrega?->excepciones()->whereNull('revocado_at')->get() ?? [], $aulaVirtual);
            $puedeEntregar = DisponibilidadEntrega::permite($aulaVirtual, $aulaTarea, $entrega, $condiciones);
        } else {
            $matricula = null;
            $entregas = $aulaTarea->entregas;
            $puedeEntregar = false;
            $condiciones = CondicionesIndividualesCampusService::tarea($aulaTarea, [], $aulaVirtual);
        }

        if ($esDocente) {
            foreach ($entregas as $entrega) {
                $entrega->setRelation('versiones', $entrega->versiones->filter(fn ($version) =>
                    $version->estado === 'enviada' && (! $pendientes || $version->id === $seleccion
                        || (! $version->calificada_at && ! $version->devuelta_at))
                ));
            }
            $entregas = $entregas->filter(fn ($entrega) => $entrega->versiones->isNotEmpty());
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.tareas.show', [
            'aula' => $aulaVirtual,
            'tarea' => $aulaTarea,
            'entregas' => $entregas,
            'seleccion' => $seleccion,
            'pendientes' => $pendientes,
            'matricula' => $matricula,
            'esDocente' => $esDocente,
            'puedeRevisar' => $esDocente && Gate::forUser($user)->allows('manage', $aulaVirtual),
            'puedeEntregar' => $puedeEntregar,
            'condiciones' => $condiciones,
            'panelExcepciones' => $esDocente
                ? app(ConsultarExcepcionesCampusService::class)->panel($request, $aulaVirtual, $aulaTarea, Gate::forUser($user)->allows('manageSections', $aulaVirtual)) : null,
            'paginaAula' => 'asignaciones',
        ]);
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, GestionarTareasCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manageSections');
        $servicio->guardarTarea($aulaVirtual, $aulaSeccion, $user, $this->validarTarea($request, $aulaVirtual));

        return back()->with('success', 'La tarea fue creada como borrador.');
    }

    public function update(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, AulaTarea $aulaTarea, GestionarTareasCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manageSections');
        $this->asegurarTarea($aulaVirtual, $aulaTarea);
        $servicio->guardarTarea($aulaVirtual, $aulaSeccion, $user, $this->validarTarea($request, $aulaVirtual), $aulaTarea);

        return back()->with('success', 'La tarea fue actualizada.');
    }

    public function estado(Request $request, AulaVirtual $aulaVirtual, AulaTarea $aulaTarea, GestionarTareasCampusService $servicio): RedirectResponse
    {
        $this->autorizarGestion($request, $aulaVirtual, 'manageSections');
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $servicio->cambiarEstado($aulaVirtual, $aulaTarea, $datos['estado']);

        return back()->with('success', 'La visibilidad de la tarea fue actualizada.');
    }

    public function entregar(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaTarea $aulaTarea,
        ResolverActorCampusService $resolver,
        GestionarTareasCampusService $servicio
    ): RedirectResponse {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $estudiante = $resolver->estudiante($user);
        abort_unless($estudiante, 403);
        $matricula = Matricula::query()
            ->where('grupo_id', $aulaVirtual->grupo_id)
            ->where('estudiante_id', $estudiante->id)
            ->whereIn('estado', ['activa', 'finalizada'])
            ->firstOrFail();
        $datos = $request->validate([
            'contenido_texto' => ['nullable', 'string', 'max:60000'],
            'url_externa' => ['nullable', 'url:http,https', 'max:2048'],
            'archivo' => ['nullable', 'file', 'max:51200'],
            'tipo_archivo' => ['nullable', Rule::in(['documento', 'imagen', 'audio', 'video'])],
            'reemplazar' => ['nullable', 'integer', 'min:1'],
            'borrador_id' => ['sometimes', 'integer', 'min:0'],
            'enlaces' => ['sometimes', 'array'],
            'enlaces.*' => ['required', 'url:http,https', 'max:2048'],
            'enviar' => ['nullable', 'boolean'],
        ]);
        $servicio->guardarEntrega($aulaVirtual, $aulaTarea, $matricula, $user, $datos, $request->file('archivo'));

        return back()->with('success', ($datos['enviar'] ?? false) ? 'La entrega fue enviada.' : 'El borrador fue guardado.');
    }

    private function volverARevision(Request $request, AulaVirtual $aula, AulaTareaEntregaVersion $version): RedirectResponse
    {
        return redirect()->route('campus.aulas.tareas.show', [
            $aula, $version->entrega->tarea, 'version' => $version->id,
            'pendientes' => (int) $request->boolean('pendientes'),
        ])->withFragment('intento-'.$version->id);
    }

    public function calificar(Request $request, AulaVirtual $aulaVirtual, AulaTareaEntregaVersion $aulaVersion, GestionarTareasCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manage');
        $datos = $request->validate([
            'puntos_obtenidos' => ['nullable', 'numeric', 'min:0'],
            'retroalimentacion' => ['nullable', 'string', 'max:16000'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);
        $servicio->calificar($aulaVirtual, $aulaVersion, $user, $datos);

        return $this->volverARevision($request, $aulaVirtual, $aulaVersion)->with('success', 'La entrega fue revisada y la calificación interna se actualizó.');
    }

    public function devolver(Request $request, AulaVirtual $aulaVirtual, AulaTareaEntregaVersion $aulaVersion, GestionarTareasCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual, 'manage');
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:2000']]);
        $servicio->devolver($aulaVirtual, $aulaVersion, $user, $datos['motivo']);

        return $this->volverARevision($request, $aulaVirtual, $aulaVersion)->with('success', 'La entrega fue devuelta para corrección.');
    }

    public function descargarArchivo(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaTareaEntregaVersion $aulaVersion,
        AulaTareaEntregaArchivo $aulaEntregaArchivo,
        AutorizarAulaVirtualService $autorizacion,
        ResolverActorCampusService $resolver
    ): StreamedResponse {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $aulaVersion->loadMissing('entrega.tarea.actividad.contenido.seccion');
        abort_unless(
            (int) $aulaVersion->entrega->tarea->actividad->contenido->seccion->aula_virtual_id === (int) $aulaVirtual->id
            && (int) $aulaEntregaArchivo->aula_tarea_entrega_version_id === (int) $aulaVersion->id,
            404
        );

        if ($autorizacion->puedeVerComoDocente($user, $aulaVirtual)) {
            abort_unless($aulaVersion->estado === 'enviada', 403);
        } else {
            $estudiante = $resolver->estudiante($user);
            abort_unless($estudiante, 403);
            abort_unless(
                Matricula::query()
                    ->whereKey($aulaVersion->entrega->matricula_id)
                    ->where('estudiante_id', $estudiante->id)
                    ->exists(),
                403
            );
        }

        $archivo = $aulaEntregaArchivo->archivo;
        abort_unless($archivo?->estado === 'disponible', 404);
        abort_unless(Storage::disk($archivo->disco)->exists($archivo->ruta_archivo), 404);

        return Storage::disk($archivo->disco)->download(
            $archivo->ruta_archivo,
            $archivo->nombre_original,
            ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']
        );
    }

    private function validarTarea(Request $request, AulaVirtual $aula): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:200'],
            'descripcion' => ['required', 'string', 'max:60000'],
            'puntos_maximos' => ['nullable', 'numeric', 'gt:0'],
            'aula_bloque_calificacion_id' => ['nullable', Rule::exists('aula_bloques_calificacion', 'id')->where('aula_virtual_id', $aula->id)],
            'disponible_desde' => ['nullable', 'date'],
            'fecha_limite' => ['nullable', 'date', 'after_or_equal:disponible_desde'],
            'cierre_entregas' => ['nullable', 'date', 'after_or_equal:fecha_limite'],
            'permite_tardias' => ['nullable', 'boolean'],
            'permite_reenvio' => ['nullable', 'boolean'],
            'intentos_maximos' => ['nullable', 'integer', 'min:1', 'max:100'],
            'metodo_calificacion_intentos' => ['required', Rule::in(['mejor', 'primero', 'ultimo', 'promedio'])],
            'modalidades' => ['required', 'array', 'min:1'],
            'modalidades.*' => ['required', 'distinct', Rule::in(['documento', 'imagen', 'audio', 'video', 'texto', 'enlace', 'presencial'])],
        ]);

        if (blank($datos['fecha_limite'] ?? null) && ($datos['permite_tardias'] ?? false)) {
            throw ValidationException::withMessages(['permite_tardias' => 'Las entregas tardías requieren una fecha límite.']);
        }
        if (! ($datos['permite_tardias'] ?? false) && filled($datos['cierre_entregas'] ?? null)
            && ($datos['cierre_entregas'] !== ($datos['fecha_limite'] ?? null))) {
            throw ValidationException::withMessages(['cierre_entregas' => 'Sin entregas tardías, el cierre debe coincidir con la fecha límite.']);
        }

        return $datos;
    }

    private function autorizarVista(Request $request, AulaVirtual $aula): \App\Models\User
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('view', $aula);

        return $user;
    }

    private function autorizarGestion(Request $request, AulaVirtual $aula, string $habilidad): \App\Models\User
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize($habilidad, $aula);

        return $user;
    }

    private function asegurarTarea(AulaVirtual $aula, AulaTarea $tarea): void
    {
        abort_unless(
            $tarea->actividad()->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->exists(),
            404
        );
    }

    private function cargarAula(AulaVirtual $aula): void
    {
        $aula->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);
    }
}
