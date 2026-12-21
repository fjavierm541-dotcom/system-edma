<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Services\Campus\Asignaciones\ObtenerAsignacionesCampusService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AsignacionCampusController extends Controller
{
    public function index(Request $request, ObtenerAsignacionesCampusService $servicio): View
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        $datos = $request->validate([
            'aula' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(['tarea', 'evaluacion'])],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $resultado = $servicio->ejecutar($user, isset($datos['aula']) ? (int) $datos['aula'] : null, $datos['tipo'] ?? null, $datos['buscar'] ?? null);

        return view('campus.asignaciones.index', [
            ...$resultado,
            'aulaSeleccionada' => isset($datos['aula']) ? (int) $datos['aula'] : null,
            'tipoSeleccionado' => $datos['tipo'] ?? null,
            'buscar' => $datos['buscar'] ?? '',
        ]);
    }
}
