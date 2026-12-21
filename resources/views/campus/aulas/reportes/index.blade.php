@extends('layouts.campus')

@section('title', 'Reportes | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    <section class="campus-module-panel">
        <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Consulta y exportación</span><h2>Reportes del aula</h2><p>La información corresponde exclusivamente al libro interno del Campus.</p></div></div>
        <form class="campus-calendar-filters" method="GET" action="{{ route('campus.aulas.reportes', $aula) }}">
            <label>Reporte<select class="form-select" name="tipo"><option value="calificaciones" @selected($tipo==='calificaciones')>Calificaciones internas</option><option value="asistencia" @selected($tipo==='asistencia')>Asistencia</option><option value="tareas" @selected($tipo==='tareas')>Tareas y entregas</option><option value="evaluaciones" @selected($tipo==='evaluaciones')>Resultados de evaluaciones</option></select></label>
            @if($es_docente)<label>Estudiante<select class="form-select" name="matricula"><option value="">Todos</option>@foreach($matriculas as $matricula)<option value="{{ $matricula->id }}" @selected($matriculaSeleccionada===$matricula->id)>{{ $matricula->estudiante?->codigo_estudiante }} · {{ $matricula->estudiante?->persona?->nombre_completo }}</option>@endforeach</select></label>@endif
            <button class="campus-sections__submit"><i class="bi bi-funnel"></i> Consultar</button>
            <a class="btn btn-outline-primary" href="{{ route('campus.aulas.reportes.exportar', ['aulaVirtual'=>$aula,'tipo'=>$tipo,'matricula'=>$matriculaSeleccionada]) }}"><i class="bi bi-filetype-csv"></i> Descargar CSV</a>
        </form>

        <div class="table-responsive mt-4"><table class="table align-middle campus-report-table"><thead><tr>@foreach($columnas as $etiqueta)<th>{{ $etiqueta }}</th>@endforeach</tr></thead><tbody>
            @forelse($filas as $fila)<tr>@foreach(array_keys($columnas) as $campo)<td>{{ $fila[$campo] ?? '—' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columnas) }}"><div class="campus-empty-state"><span><i class="bi bi-file-earmark-bar-graph"></i></span><h2>No hay información disponible</h2><p>Cambia los filtros o consulta nuevamente cuando existan registros autorizados.</p></div></td></tr>@endforelse
        </tbody></table></div>
    </section>
@endsection
