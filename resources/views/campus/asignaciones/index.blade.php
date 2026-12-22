@extends('layouts.campus')

@section('title', 'Asignaciones | Campus EDMA')

@section('content')
    <nav class="campus-breadcrumb" aria-label="Ruta de navegación"><a href="{{ route('campus.inicio') }}">Inicio</a><i class="bi bi-chevron-right" aria-hidden="true"></i><span>Asignaciones</span></nav>
    <header class="campus-welcome"><div class="campus-welcome__content"><span class="campus-welcome__eyebrow">Trabajo académico</span><h1>Asignaciones</h1><p>Consulta tareas y evaluaciones de todas tus aulas autorizadas.</p></div><span class="campus-welcome__icon"><i class="bi bi-clipboard-check"></i></span></header>
    <section class="campus-module-panel">
        <form class="campus-calendar-filters" method="GET" action="{{ route('campus.asignaciones') }}">
            <label>Buscar<input class="form-control" name="buscar" value="{{ $buscar }}" maxlength="100" placeholder="Título"></label>
            <label>Aula<select class="form-select" name="aula"><option value="">Todas mis aulas</option>@foreach($aulas as $aula)<option value="{{$aula->id}}" @selected($aulaSeleccionada===$aula->id)>{{$aula->grupoHistorico?->nombre ?? 'Aula '.$aula->id}}</option>@endforeach</select></label>
            <label>Tipo<select class="form-select" name="tipo"><option value="">Todos</option><option value="tarea" @selected($tipoSeleccionado==='tarea')>Tareas</option><option value="evaluacion" @selected($tipoSeleccionado==='evaluacion')>Evaluaciones</option></select></label>
            <button class="campus-sections__submit"><i class="bi bi-funnel"></i> Aplicar</button>
        </form>
        <div class="campus-resource-grid mt-4">
            @forelse($asignaciones as $asignacion)
                <article class="campus-resource-card campus-task-card">
                    <div class="campus-resource-card__title">
                        <i class="bi {{ $asignacion['tipo']==='tarea'?'bi-clipboard-check':'bi-ui-checks-grid' }}"></i>
                        <div><h3>{{$asignacion['titulo']}}</h3><small>{{$asignacion['tipo_etiqueta']}} · {{$asignacion['aula']}}</small></div>
                        <span class="campus-assignment-status campus-assignment-status--{{ $asignacion['estado_visual']['clave'] }}"><i class="bi {{ $asignacion['estado_visual']['icono'] }}" aria-hidden="true"></i> {{ $asignacion['estado_visual']['etiqueta'] }}</span>
                    </div>
                    <p>{{str($asignacion['descripcion'])->limit(160)}}</p>
                    <div class="campus-task-meta">@if($asignacion['fecha'])<span><i class="bi bi-calendar-event"></i> {{$asignacion['fecha']->format('d/m/Y H:i')}}</span>@else<span><i class="bi bi-calendar-minus"></i> Sin fecha definida</span>@endif</div>
                    @if($asignacion['individual'] ?? false)
                        <span class="badge text-bg-primary mb-2">Condiciones individuales</span>
                        @foreach($asignacion['fechas_adicionales'] as $etiqueta => $fecha)
                            <p class="small mb-2">{{ $etiqueta }}: {{ $fecha->format('d/m/Y H:i') }}</p>
                        @endforeach
                    @endif
                    <a class="campus-resource-link" href="{{$asignacion['url']}}">Abrir {{$asignacion['tipo_etiqueta']}} <i class="bi bi-arrow-right"></i></a>
                </article>
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-clipboard-check"></i></span><h2>No hay asignaciones disponibles</h2><p>Las tareas y evaluaciones autorizadas aparecerán aquí.</p></div>
            @endforelse
        </div>
    </section>
@endsection
