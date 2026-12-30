<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaAsistencia;
use App\Models\AulaSesionClase;
use App\Models\AulaVirtual;
use App\Models\Matricula;
use App\Services\Campus\Asistencia\GestionarAsistenciaCampusService;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ResolverActorCampusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AsistenciaCampusController extends Controller
{
    public function index(Request $request, AulaVirtual $aulaVirtual, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver, GestionarAsistenciaCampusService $servicio): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $consulta = AulaSesionClase::query()->where('aula_virtual_id', $aulaVirtual->id)->withCount(['asistencias', 'asistencias as pendientes_count' => fn ($query) => $query->where('estado', 'pendiente')])->orderByDesc('inicio_at');
        $asistencias = collect();
        $resumen = null;
        if (! $esDocente) {
            $matricula = $this->matricula($resolver, $user, $aulaVirtual);
            $consulta->whereHas('asistencias', fn ($query) => $query->where('matricula_id', $matricula->id));
            $asistencias = AulaAsistencia::query()->where('matricula_id', $matricula->id)->whereHas('sesionClase', fn ($query) => $query->where('aula_virtual_id', $aulaVirtual->id))->with('sesionClase')->get();
            $resumen = $servicio->resumen($asistencias);
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.asistencia.index', [
            'aula' => $aulaVirtual, 'sesiones' => $consulta->get(), 'asistencias' => $asistencias,
            'resumen' => $resumen, 'esDocente' => $esDocente,
            'puedeGestionar' => $esDocente && $aulaVirtual->estado === 'activa' && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'asistencia',
        ]);
    }

    public function generar(Request $request, AulaVirtual $aulaVirtual, \App\Services\Campus\Asistencia\GenerarSesionesService $servicio): View|RedirectResponse
    {
        $actor = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'accion' => ['required', 'in:consultar,confirmar'],
            'sesiones' => ['required_if:accion,confirmar', 'array', 'max:900'],
            'sesiones.*' => ['string', 'regex:/^\d{14}-\d{14}$/'],
        ]);
        if ($datos['accion'] === 'confirmar') {
            $total = $servicio->confirmar($aulaVirtual, $actor, $datos);

            return redirect()->route('campus.aulas.asistencia', $aulaVirtual)
                ->with('success', "Sesiones creadas: $total. Se omitieron los horarios ocupados o que cambiaron.");
        }

        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.asistencia.generar', [
            'aula' => $aulaVirtual, 'datos' => $datos,
            'opciones' => collect($servicio->proponer($aulaVirtual, $actor, $datos)),
        ]);
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, GestionarAsistenciaCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['inicio_at' => ['required', 'date'], 'fin_at' => ['required', 'date', 'after:inicio_at'], 'observaciones' => ['nullable', 'string', 'max:4000']]);
        $sesion = $servicio->crearSesion($aulaVirtual, $user, $datos);

        return redirect()->route('campus.aulas.asistencia.show', [$aulaVirtual, $sesion])->with('success', 'La sesión fue creada y su listado histórico fue generado.');
    }

    public function show(Request $request, AulaVirtual $aulaVirtual, AulaSesionClase $aulaSesion, AutorizarAulaVirtualService $autorizacion, ResolverActorCampusService $resolver): View
    {
        $user = $this->autorizarVista($request, $aulaVirtual);
        abort_unless((int) $aulaSesion->aula_virtual_id === (int) $aulaVirtual->id, 404);
        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $aulaSesion->load(['asistencias.matricula.estudiante.persona', 'asistencias.historial.cambiadoPor']);
        if (! $esDocente) {
            $matricula = $this->matricula($resolver, $user, $aulaVirtual);
            abort_unless($aulaSesion->asistencias->contains('matricula_id', $matricula->id), 403);
            $aulaSesion->setRelation('asistencias', $aulaSesion->asistencias->where('matricula_id', $matricula->id)->values());
        }
        $this->cargarAula($aulaVirtual);

        return view('campus.aulas.asistencia.show', [
            'aula' => $aulaVirtual, 'sesion' => $aulaSesion, 'esDocente' => $esDocente,
            'puedeGestionar' => $esDocente && $aulaVirtual->estado === 'activa' && Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'asistencia',
        ]);
    }

    public function registrar(Request $request, AulaVirtual $aulaVirtual, AulaSesionClase $aulaSesion, GestionarAsistenciaCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate([
            'asistencias' => ['required', 'array'],
            'asistencias.*.estado' => ['required', 'in:pendiente,presente,ausente,tardanza,ausente_justificada'],
            'asistencias.*.observaciones' => ['nullable', 'string', 'max:4000'],
            'motivo' => ['required', 'string', 'max:2000'],
        ]);
        $servicio->registrar($aulaVirtual, $aulaSesion, $user, $datos['asistencias'], $datos['motivo']);

        return back()->with('success', 'La asistencia fue actualizada y auditada.');
    }

    public function cancelar(Request $request, AulaVirtual $aulaVirtual, AulaSesionClase $aulaSesion, GestionarAsistenciaCampusService $servicio): RedirectResponse
    {
        $user = $this->autorizarGestion($request, $aulaVirtual);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:2000']]);
        $servicio->cancelar($aulaVirtual, $aulaSesion, $user, $datos['motivo']);

        return back()->with('success', 'La sesión fue cancelada.');
    }

    private function matricula(ResolverActorCampusService $resolver, $user, AulaVirtual $aula): Matricula
    {
        $estudiante = $resolver->estudiante($user); abort_unless($estudiante, 403);
        return Matricula::query()->where('grupo_id', $aula->grupo_id)->where('estudiante_id', $estudiante->id)->whereIn('estado', ['activa', 'finalizada'])->firstOrFail();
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
