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
        $reporte = $servicio->ejecutar($aulaVirtual, $user, $tipo, isset($datos['matricula']) ? (int) $datos['matricula'] : null, $datos);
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

    public function exportar(Request $request, AulaVirtual $aulaVirtual, string $tipo, ConstruirReporteCampusService $servicio, ExportarCsvSeguroCampusService $csv, \App\Services\Campus\Reportes\ExportarDocumentoService $documento, string $formato = 'csv'): StreamedResponse
    {
        $request->merge(['tipo' => $tipo]);
        [$user, $datos] = $this->autorizarYValidar($request, $aulaVirtual);
        $reporte = $servicio->ejecutar($aulaVirtual, $user, $datos['tipo'], isset($datos['matricula']) ? (int) $datos['matricula'] : null, $datos);
        if ($formato !== 'csv') {
            abort_unless($reporte['es_docente'] && in_array($tipo, ['calificaciones', 'asistencia'], true), 403);
            $grupo = $aulaVirtual->grupoHistorico;
            $responsables = $grupo->docentes()->where('activo', true)->with('docente.empleado.persona')->get()
                ->map(fn ($asignacion) => $asignacion->docente?->empleado?->persona?->nombre_completo)->filter()->unique()->implode(', ');
            $info = [
                'EDMA · Campus' => $tipo === 'calificaciones' ? 'Calificaciones internas · Sin validez oficial' : 'Asistencia',
                'Programa y nivel' => $grupo->nivelHistorico->programaHistorico->nombre.' · '.$grupo->nivelHistorico->nombre,
                'Grupo y período' => $grupo->nombre.' · '.$grupo->periodoAcademicoHistorico->nombre,
                'Docente' => $responsables ?: 'Sin asignación vigente',
                'Generado' => now()->format('d/m/Y H:i'),
            ];
            if ($tipo === 'asistencia') {
                $info['Intervalo'] = ($datos['desde'] ?? 'Inicio').' al '.($datos['hasta'] ?? 'Fin').' · Totales por estudiante en sesiones registradas';
            }

            return $documento->descargar("EDMA-$tipo-$aulaVirtual->id", $formato, $info, $reporte);
        }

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
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), 'after_or_equal:desde')],
            'matricula' => ['nullable', 'integer'],
        ]);

        return [$user, $datos];
    }
}
