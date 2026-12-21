@extends('layouts.campus')

@section('title', 'Calendario | Campus EDMA')

@section('content')
    <header class="campus-welcome campus-calendar-heading">
        <div><span class="campus-welcome__eyebrow">Agenda académica</span><h1>Calendario</h1><p>Tareas, evaluaciones y sesiones de tus aulas en la zona horaria {{ config('app.timezone') }}.</p></div>
        <span class="campus-classroom-header__role"><i class="bi bi-clock"></i> {{ now()->format('d/m/Y H:i') }}</span>
    </header>

    <section class="campus-module-panel">
        <form class="campus-calendar-filters" method="GET" action="{{ route('campus.calendario') }}">
            <label>Mes<input class="form-control" type="month" name="mes" value="{{ $mes->format('Y-m') }}"></label>
            <label>Aula<select class="form-select" name="aula"><option value="">Todas mis aulas</option>@foreach($aulas as $aula)<option value="{{ $aula->id }}" @selected($aulaSeleccionada===$aula->id)>{{ $aula->grupoHistorico?->nombre ?? 'Aula '.$aula->id }}</option>@endforeach</select></label>
            <label>Tipo<select class="form-select" name="tipo"><option value="">Todos</option><option value="tarea" @selected($tipoSeleccionado==='tarea')>Tareas</option><option value="evaluacion" @selected($tipoSeleccionado==='evaluacion')>Evaluaciones</option><option value="sesion" @selected($tipoSeleccionado==='sesion')>Sesiones</option></select></label>
            <button class="campus-sections__submit"><i class="bi bi-funnel"></i> Aplicar</button>
        </form>

        <div class="campus-calendar-toolbar">
            <a class="btn btn-light" href="{{ route('campus.calendario', ['mes'=>$mes->copy()->subMonth()->format('Y-m'),'aula'=>$aulaSeleccionada,'tipo'=>$tipoSeleccionado]) }}" aria-label="Mes anterior"><i class="bi bi-chevron-left"></i></a>
            <h2>{{ $mes->translatedFormat('F Y') }}</h2>
            <a class="btn btn-light" href="{{ route('campus.calendario', ['mes'=>$mes->copy()->addMonth()->format('Y-m'),'aula'=>$aulaSeleccionada,'tipo'=>$tipoSeleccionado]) }}" aria-label="Mes siguiente"><i class="bi bi-chevron-right"></i></a>
        </div>

        @php
            $inicioCuadricula=$mes->copy()->startOfMonth()->startOfWeek();
            $finCuadricula=$mes->copy()->endOfMonth()->endOfWeek();
            $porDia=$eventos_mes->groupBy(fn($evento)=>$evento['fecha']->format('Y-m-d'));
        @endphp
        <div class="campus-calendar-weekdays" aria-hidden="true">@foreach(['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'] as $dia)<span>{{ $dia }}</span>@endforeach</div>
        <div class="campus-calendar-grid">
            @for($dia=$inicioCuadricula->copy();$dia->lte($finCuadricula);$dia->addDay())
                @php($eventosDia=$porDia->get($dia->format('Y-m-d'),collect()))
                <article @class(['campus-calendar-day','is-outside'=>!$dia->isSameMonth($mes),'is-today'=>$dia->isToday()])>
                    <time datetime="{{ $dia->format('Y-m-d') }}">{{ $dia->day }}</time>
                    @foreach($eventosDia as $evento)
                        <a class="campus-calendar-event campus-calendar-event--{{ $evento['tipo'] }}" href="{{ $evento['url'] }}" title="{{ $evento['titulo'] }} · {{ $evento['aula'] }}">
                            <span>{{ $evento['fecha']->format('H:i') }}</span> {{ str($evento['titulo'])->limit(28) }}
                        </a>
                    @endforeach
                </article>
            @endfor
        </div>
    </section>

    <section class="campus-module-panel">
        <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Agenda</span><h2>Próximos eventos</h2><p>Accede directamente a cada actividad.</p></div></div>
        <div class="campus-calendar-upcoming">
            @forelse($proximos as $evento)
                <a class="campus-calendar-upcoming__item" href="{{ $evento['url'] }}"><span class="campus-calendar-upcoming__date"><strong>{{ $evento['fecha']->format('d') }}</strong>{{ $evento['fecha']->translatedFormat('M') }}</span><span><small>{{ $evento['tipo_etiqueta'] }} · {{ $evento['aula'] }}</small><strong>{{ $evento['titulo'] }}</strong><em>{{ $evento['fecha']->format('d/m/Y H:i') }}</em></span><i class="bi bi-chevron-right"></i></a>
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-calendar-check"></i></span><h2>No hay eventos próximos</h2><p>Los eventos autorizados aparecerán aquí.</p></div>
            @endforelse
        </div>
    </section>
@endsection
