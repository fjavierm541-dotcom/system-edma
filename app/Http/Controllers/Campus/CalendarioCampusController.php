<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Services\Campus\Calendario\ObtenerCalendarioCampusService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CalendarioCampusController extends Controller
{
    public function index(Request $request, ObtenerCalendarioCampusService $servicio): View
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        $datos = $request->validate([
            'mes' => ['nullable', 'date_format:Y-m'],
            'aula' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(['tarea', 'evaluacion', 'examen', 'quiz'])],
        ]);
        $mes = Carbon::createFromFormat('!Y-m', $datos['mes'] ?? now()->format('Y-m'), config('app.timezone'))->startOfMonth();
        $resultado = $servicio->ejecutar($user, $mes, isset($datos['aula']) ? (int) $datos['aula'] : null, $datos['tipo'] ?? null);

        return view('campus.calendario.index', [
            ...$resultado,
            'mes' => $mes,
            'aulaSeleccionada' => isset($datos['aula']) ? (int) $datos['aula'] : null,
            'tipoSeleccionado' => $datos['tipo'] ?? null,
        ]);
    }
}
