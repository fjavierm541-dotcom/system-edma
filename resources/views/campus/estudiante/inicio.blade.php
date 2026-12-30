@extends('layouts.campus')

@section('title', 'Inicio estudiante | Campus EDMA')

@section('content')
    <section class="campus-welcome campus-student-welcome" aria-labelledby="campus-page-title">
        <div class="campus-welcome__content">
            <span class="campus-welcome__eyebrow">Campus Estudiante</span>
            <h1 id="campus-page-title">Hola, {{ $nombres }}</h1>
            <p>Continúa tu aprendizaje y accede a las aulas que forman parte de tu recorrido académico.</p>
        </div>
        <span class="campus-welcome__icon" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
    </section>

    <section class="campus-dashboard-classrooms" aria-labelledby="mis-aulas-title">
        <div class="campus-dashboard-section-heading campus-dashboard-section-heading--actions">
            <div>
                <span>Tu aprendizaje</span>
                <h2 id="mis-aulas-title">Mis aulas</h2>
            </div>
            <a href="{{ route('campus.aulas') }}" class="campus-dashboard-see-all">
                Ver todas <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        </div>

        @if ($aulas->isEmpty())
            <div class="campus-empty-state campus-empty-state--dashboard">
                <span aria-hidden="true"><i class="bi bi-journal-bookmark"></i></span>
                <h2>Aún no tienes aulas disponibles</h2>
                <p>Cuando tu matrícula y el aula de tu grupo estén habilitadas, encontrarás aquí tu espacio de aprendizaje.</p>
            </div>
        @else
            <div class="campus-aulas-grid campus-aulas-grid--dashboard">
                @foreach ($aulas as $aula)
                    <x-campus.aula-card :aula="$aula" />
                @endforeach
            </div>
        @endif
    </section>

    <section class="campus-module-panel" aria-labelledby="proximas-asignaciones-title">
        <div class="campus-dashboard-section-heading campus-dashboard-section-heading--actions"><div><span>Agenda académica</span><h2 id="proximas-asignaciones-title">Próximas asignaciones</h2></div><a href="{{ route('campus.asignaciones') }}" class="campus-dashboard-see-all">Ver todas <i class="bi bi-arrow-right"></i></a></div>
        @if($proximasAsignaciones->isEmpty())
            <div class="campus-empty-state campus-empty-state--dashboard"><span><i class="bi bi-calendar-check"></i></span><h2>No hay asignaciones próximas</h2><p>Aquí verás las tareas, exámenes y quizzes de los próximos 60 días.</p></div>
        @else
            <div class="campus-calendar-upcoming">@foreach($proximasAsignaciones as $asignacion)<a class="campus-calendar-upcoming__item" href="{{ $asignacion['url'] }}"><span class="campus-calendar-upcoming__date campus-calendar-event--{{ $asignacion['tipo'] }}"><strong>{{ $asignacion['fecha']->format('d') }}</strong>{{ $asignacion['fecha']->translatedFormat('M') }}</span><span><small>{{ $asignacion['tipo_etiqueta'] }} · {{ $asignacion['aula'] }}</small><strong>{{ $asignacion['titulo'] }}</strong><em>{{ $asignacion['fecha']->format('d/m/Y H:i') }}</em></span><i class="bi bi-chevron-right"></i></a>@endforeach</div>
        @endif
    </section>

    @if($anunciosRecientes->isNotEmpty())
        <section class="campus-module-panel" aria-labelledby="anuncios-recientes-title"><div class="campus-dashboard-section-heading"><div><span>Información reciente</span><h2 id="anuncios-recientes-title">Anuncios</h2></div></div><div class="campus-calendar-upcoming">@foreach($anunciosRecientes as $anuncio)<a class="campus-calendar-upcoming__item" href="{{ route('campus.aulas.contenidos',$anuncio->aula_virtual_id) }}#anuncio-{{ $anuncio->id }}"><span class="campus-calendar-upcoming__date"><i class="bi bi-megaphone"></i></span><span><small>{{ $anuncio->aulaVirtual?->grupoHistorico?->nombre }}</small><strong>{{ $anuncio->titulo }}</strong><em>{{ $anuncio->publicado_at?->format('d/m/Y H:i') }}</em></span><i class="bi bi-chevron-right"></i></a>@endforeach</div></section>
    @endif
@endsection
