<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaVirtual;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Reportes\ConstruirReporteCampusService;
use App\Services\Campus\Reportes\ExportarCsvSeguroCampusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteCampusController extends Controller
{
    public function index(Request $request, AulaVirtual $aulaVirtual, ConstruirReporteCampusService $servicio, AutorizarAulaVirtualService $autorizacion): View
    {
        [$user, $datos] = $this->autorizarYValidar($request, $aulaVirtual);
        $tipo = $datos['tipo'] ?? 'calificaciones';
        $reporte = $servicio->ejecutar($aulaVirtual, $user, $tipo, isset($datos['matricula']) ? (int) $datos['matricula'] : null);
        $aulaVirtual->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);

        return view('campus.aulas.reportes.index', [
            'aula' => $aulaVirtual,
            'tipo' => $tipo,
            'matriculaSeleccionada' => isset($datos['matricula']) ? (int) $datos['matricula'] : null,
            'puedeGestionar' => $autorizacion->puedeVerComoDocente($user, $aulaVirtual),
            'paginaAula' => 'calificaciones',
            ...$reporte,
        ]);
    }

    public function exportar(Request $request, AulaVirtual $aulaVirtual, string $tipo, ConstruirReporteCampusService $servicio, ExportarCsvSeguroCampusService $csv): StreamedResponse
    {
        $request->merge(['tipo' => $tipo]);
        [$user, $datos] = $this->autorizarYValidar($request, $aulaVirtual);
        $reporte = $servicio->ejecutar($aulaVirtual, $user, $datos['tipo'], isset($datos['matricula']) ? (int) $datos['matricula'] : null);
        $nombre = "campus-aula-{$aulaVirtual->id}-{$datos['tipo']}-".now()->format('Ymd-His').'.csv';

        return $csv->descargar($nombre, $reporte['columnas'], $reporte['filas']);
    }

    private function autorizarYValidar(Request $request, AulaVirtual $aula): array
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('view', $aula);
        $datos = $request->validate([
            'tipo' => ['nullable', Rule::in(['calificaciones', 'asistencia', 'tareas', 'evaluaciones'])],
            'matricula' => ['nullable', 'integer'],
        ]);

        return [$user, $datos];
    }
}
