<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaAnuncio;
use App\Models\AulaVirtual;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\GestionarCicloVidaAulaService;
use App\Services\Campus\Aulas\ListarAulasAutorizadasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AulaCampusController extends Controller
{
    public function index(
        Request $request,
        ListarAulasAutorizadasService $servicio
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);
        $estados = $servicio->estadosPermitidos($user);
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys($estados))],
        ]);

        return view('campus.aulas.index', [
            'estados' => $estados,
            'aulas' => $servicio->ejecutar(
                $user,
                $datos['buscar'] ?? null,
                $datos['estado'] ?? null
            ),
            'buscar' => $datos['buscar'] ?? '',
            'estado' => $datos['estado'] ?? '',
        ]);
    }

    public function show(
        Request $request,
        AulaVirtual $aulaVirtual,
        GestionarCicloVidaAulaService $cicloVida,
        AutorizarAulaVirtualService $autorizacion
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);

        if ($aulaVirtual->estado !== 'preparacion' || ! $autorizacion->tieneMatriculaAutorizada($user, $aulaVirtual)) {
            Gate::forUser($user)->authorize('view', $aulaVirtual);
        }

        if ($aulaVirtual->grupo()->exists()) {
            $aulaVirtual = $cicloVida->ejecutar($aulaVirtual);
        }

        Gate::forUser($user)->authorize('view', $aulaVirtual);

        $this->cargarInformacionAcademica($aulaVirtual);

        return view('campus.aulas.show', [
            'aula' => $aulaVirtual,
            'puedeGestionar' => Gate::forUser($user)->allows('manage', $aulaVirtual),
            'paginaAula' => 'inicio',
        ]);
    }

    public function contenidos(
        Request $request,
        AulaVirtual $aulaVirtual,
        GestionarCicloVidaAulaService $cicloVida,
        AutorizarAulaVirtualService $autorizacion
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);

        if ($aulaVirtual->estado !== 'preparacion' || ! $autorizacion->tieneMatriculaAutorizada($user, $aulaVirtual)) {
            Gate::forUser($user)->authorize('view', $aulaVirtual);
        }

        if ($aulaVirtual->grupo()->exists()) {
            $aulaVirtual = $cicloVida->ejecutar($aulaVirtual);
        }

        Gate::forUser($user)->authorize('view', $aulaVirtual);
        $this->cargarInformacionAcademica($aulaVirtual);

        $esDocente = $autorizacion->puedeVerComoDocente($user, $aulaVirtual);
        $consultaSecciones = $aulaVirtual->secciones()
            ->orderBy('orden')
            ->orderBy('id');

        if (! $esDocente) {
            $consultaSecciones->where('estado', 'publicada');
        }

        $consultaSecciones->with(['contenidos' => function ($query) use ($esDocente): void {
            $query
                ->where('tipo', 'material')
                ->when(! $esDocente, fn ($contenido) => $contenido->where('estado', 'publicado'))
                ->with('material.archivo')
                ->orderBy('orden')
                ->orderBy('id');
        }]);

        $anuncios = AulaAnuncio::query()
            ->where('aula_virtual_id', $aulaVirtual->id)
            ->when(! $esDocente, fn ($query) => $query->where('estado', 'publicado')
                ->where(fn ($fecha) => $fecha->whereNull('publicar_at')->orWhere('publicar_at', '<=', now())))
            ->orderByDesc('fijado')
            ->orderByDesc('publicado_at')
            ->orderByDesc('id')
            ->get();

        return view('campus.aulas.contenidos', [
            'aula' => $aulaVirtual,
            'secciones' => $consultaSecciones->get(),
            'anuncios' => $anuncios,
            'esDocente' => $esDocente,
            'puedeGestionarSecciones' => Gate::forUser($user)->allows('manageSections', $aulaVirtual),
            'paginaAula' => 'contenidos',
        ]);
    }

    private function cargarInformacionAcademica(AulaVirtual $aula): void
    {
        $aula->load([
            'grupoHistorico.nivelHistorico.programaHistorico',
            'grupoHistorico.periodoAcademicoHistorico',
        ]);
    }
}
