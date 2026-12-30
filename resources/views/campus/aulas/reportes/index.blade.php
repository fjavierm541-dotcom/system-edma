@extends('layouts.campus')

@section('title', 'Reportes | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    <section class="campus-module-panel">
        <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Consulta y exportación</span><h2>Reportes del aula</h2><p>La información corresponde exclusivamente al libro interno del Campus.</p></div></div>
        <form class="campus-calendar-filters" method="GET" action="{{ route('campus.aulas.reportes', $aula) }}">
            <label>Reporte<select class="form-select" name="tipo"><option value="calificaciones" @selected($tipo==='calificaciones')>Calificaciones internas</option><option value="asistencia" @selected($tipo==='asistencia')>Asistencia</option><option value="tareas" @selected($tipo==='tareas')>Tareas y entregas</option><option value="evaluaciones" @selected($tipo==='evaluaciones')>Resultados de evaluaciones</option></select></label>
            @if($es_docente)<label>Estudiante<select class="form-select" name="matricula"><option value="">Todos</option>@foreach($matriculas as $matricula)<option value="{{ $matricula->id }}" @selected($matriculaSeleccionada===$matricula->id)>{{ $matricula->estudiante?->codigo_estudiante }} · {{ $matricula->estudiante?->persona?->nombre_completo }}</option>@endforeach</select></label>@endif
            @if($tipo === 'asistencia')
                <label>Desde<input type="date" class="form-control" name="desde" value="{{ request('desde') }}"></label>
                <label>Hasta<input type="date" class="form-control" name="hasta" value="{{ request('hasta') }}"></label>
            @endif
            <button class="campus-sections__submit"><i class="bi bi-funnel"></i> Consultar</button>
            @php
                $formatos = $es_docente && in_array($tipo, ['calificaciones', 'asistencia']) ? ['xlsx'=>'Excel', 'pdf'=>'PDF', 'csv'=>'CSV'] : ['csv'=>'CSV'];
                $parametros = ['aulaVirtual'=>$aula, 'tipo'=>$tipo, 'matricula'=>$matriculaSeleccionada] + request()->only('desde','hasta');
            @endphp
            <div class="dropdown">
                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Exportar</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach($formatos as $extension=>$nombre)
                        <li><a class="dropdown-item" href="{{ $extension === 'csv' ? route('campus.aulas.reportes.exportar', $parametros) : route('campus.aulas.reportes.documento', $parametros + ['formato'=>$extension]) }}">{{ $nombre }}</a></li>
                    @endforeach
                </ul>
            </div>
        </form>

        <div class="table-responsive mt-4"><table class="table align-middle campus-report-table"><thead><tr>@foreach($columnas as $etiqueta)<th>{{ $etiqueta }}</th>@endforeach</tr></thead><tbody>
            @forelse($filas as $fila)<tr>@foreach(array_keys($columnas) as $campo)<td>{{ $fila[$campo] ?? '—' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columnas) }}"><div class="campus-empty-state"><span><i class="bi bi-file-earmark-bar-graph"></i></span><h2>No hay información disponible</h2><p>Cambia los filtros o consulta nuevamente cuando existan registros autorizados.</p></div></td></tr>@endforelse
        </tbody></table></div>
    </section>
@endsection
