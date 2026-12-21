<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaForo;
use App\Models\AulaForoParticipacion;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use App\Services\Campus\Foros\GestionarForosCampusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForoCampusController extends Controller
{
    public function index(Request $request, AulaVirtual $aulaVirtual, AutorizarAulaVirtualService $autorizacion): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $consulta = AulaForo::query()->whereHas('contenido.seccion', fn ($query) => $query->where('aula_virtual_id', $aulaVirtual->id))->with(['contenido.seccion'])->withCount('participaciones')->orderByDesc('id');
        if (! $esDocente) {
            $consulta->whereHas('contenido', fn ($query) => $query->where('estado', 'publicado'))->whereHas('contenido.seccion', fn ($query) => $query->where('estado', 'publicada'));
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.foros.index', [
            'aula' => $aulaVirtual, 'foros' => $consulta->get(), 'esDocente' => $esDocente,
            'puedeGestionar' => $esDocente && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'secciones' => $esDocente ? $aulaVirtual->secciones()->orderBy('orden')->get() : collect(),
            'paginaAula' => 'foros',
        ]);
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $foro = $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarForo($request));
        return redirect()->route('campus.aulas.foros.show', [$aulaVirtual, $foro])->with('success', 'El foro fue creado como borrador.');
    }

    public function show(Request $request, AulaVirtual $aulaVirtual, AulaForo $aulaForo, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $this->asegurarForo($aulaVirtual, $aulaForo);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        if (! $esDocente) abort_unless($aulaForo->contenido->estado === 'publicado' && $aulaForo->contenido->seccion->estado === 'publicada', 403);
        $matricula = $esDocente ? null : $this->matricula($resolver, $user, $aulaVirtual);
        $aulaForo->load(['contenido.seccion', 'participaciones' => fn ($query) => $query->whereNull('participacion_padre_id')->orderBy('created_at'), 'participaciones.autor.persona', 'participaciones.respuestas' => fn ($query) => $query->orderBy('created_at'), 'participaciones.respuestas.autor.persona']);
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.foros.show', [
            'aula' => $aulaVirtual, 'foro' => $aulaForo, 'esDocente' => $esDocente, 'matricula' => $matricula,
            'puedeGestionar' => $esDocente && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'foros',
        ]);
    }

    public function update(Request $request, AulaVirtual $aulaVirtual, AulaSeccion $aulaSeccion, AulaForo $aulaForo, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $servicio->guardar($aulaVirtual, $aulaSeccion, $user, $this->validarForo($request), $aulaForo);
        return back()->with('success', 'El foro fue actualizado.');
    }

    public function estado(Request $request, AulaVirtual $aulaVirtual, AulaForo $aulaForo, GestionarForosCampusService $servicio): RedirectResponse
    {
        $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['estado' => ['required', Rule::in(['borrador', 'publicado'])]]);
        $servicio->cambiarEstado($aulaVirtual, $aulaForo, $datos['estado']);
        return back()->with('success', 'La visibilidad del foro fue actualizada.');
    }

    public function participar(Request $request, AulaVirtual $aulaVirtual, AulaForo $aulaForo, ResolverActorCampusService $resolver, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $matricula = $resolver->estudiante($user) ? $this->matricula($resolver, $user, $aulaVirtual) : null;
        $datos = $request->validate(['contenido' => ['required', 'string', 'max:16000'], 'participacion_padre_id' => ['nullable', 'integer']]);
        $padre = filled($datos['participacion_padre_id'] ?? null) ? AulaForoParticipacion::query()->findOrFail($datos['participacion_padre_id']) : null;
        $servicio->participar($aulaVirtual, $aulaForo, $user, $matricula, $datos['contenido'], $padre);
        return back()->with('success', 'Tu participación fue publicada.');
    }

    public function editarParticipacion(Request $request, AulaVirtual $aulaVirtual, AulaForoParticipacion $aulaParticipacion, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $datos = $request->validate(['contenido' => ['required', 'string', 'max:16000']]);
        $servicio->editar($aulaVirtual, $aulaParticipacion, $user, $datos['contenido']);
        return back()->with('success', 'La participación fue editada.');
    }

    public function retirarParticipacion(Request $request, AulaVirtual $aulaVirtual, AulaForoParticipacion $aulaParticipacion, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $servicio->retirar($aulaVirtual, $aulaParticipacion, $user);
        return back()->with('success', 'La participación fue retirada.');
    }

    public function moderar(Request $request, AulaVirtual $aulaVirtual, AulaForoParticipacion $aulaParticipacion, GestionarForosCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['estado' => ['required', Rule::in(['visible', 'oculta'])], 'motivo' => ['required', 'string', 'max:2000']]);
        $servicio->moderar($aulaVirtual, $aulaParticipacion, $user, $datos['estado'], $datos['motivo']);
        return back()->with('success', 'La moderación fue registrada.');
    }

    private function validarForo(Request $request): array
    {
        return $request->validate(['titulo' => ['required', 'string', 'max:200'], 'descripcion' => ['nullable', 'string', 'max:60000'], 'disponible_desde' => ['nullable', 'date'], 'cierre_at' => ['nullable', 'date', 'after:disponible_desde']]);
    }

    private function matricula(ResolverActorCampusService $resolver, $user, AulaVirtual $aula): Matricula
    {
        $estudiante = $resolver->estudiante($user); abort_unless($estudiante, 403);
        return Matricula::query()->where('grupo_id', $aula->grupo_id)->where('estudiante_id', $estudiante->id)->whereIn('estado', ['activa', 'finalizada'])->firstOrFail();
    }

    private function asegurarForo(AulaVirtual $aula, AulaForo $foro): void
    {
        abort_unless($foro->contenido()->whereHas('seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))->exists(), 404);
        $foro->loadMissing('contenido.seccion');
    }

    private function autorizarVista(Request $request, AulaVirtual $aula): \App\Models\User
    {
        $user = $request->user('campus'); abort_unless($user, 403); Gate::forUser($user)->authorize('view', $aula); return $user;
    }

    private function autorizarGestion(Request $request, AulaVirtual $aula): \App\Models\User
    {
        $user = $request->user('campus'); abort_unless($user, 403); Gate::forUser($user)->authorize('manageSections', $aula); return $user;
    }

    private function cargarAula(AulaVirtual $aula): void
    {
        $aula->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);
    }
}
