<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaVirtual;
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
        $datos = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', 'in:preparacion,activa,cerrada,archivada'],
        ]);

        $user = $request->user('campus');
        abort_unless($user, 403);

        return view('campus.aulas.index', [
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
        GestionarCicloVidaAulaService $cicloVida
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);

        Gate::forUser($user)->authorize('view', $aulaVirtual);

        if ($aulaVirtual->grupo()->exists()) {
            $aulaVirtual = $cicloVida->ejecutar($aulaVirtual);
        }

        Gate::forUser($user)->authorize('view', $aulaVirtual);

        $aulaVirtual->load([
            'grupoHistorico.nivelHistorico.programaHistorico',
            'grupoHistorico.periodoAcademicoHistorico',
        ]);

        return view('campus.aulas.show', [
            'aula' => $aulaVirtual,
            'puedeGestionar' => Gate::forUser($user)->allows('manage', $aulaVirtual),
        ]);
    }
}
