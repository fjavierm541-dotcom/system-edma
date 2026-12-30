@extends('layouts.campus')

@section('title', 'Inicio docente | Campus EDMA')

@section('content')
    <section class="campus-welcome campus-teacher-welcome" aria-labelledby="campus-page-title">
        <div class="campus-welcome__content">
            <span class="campus-welcome__eyebrow">Campus Docente</span>
            <h1 id="campus-page-title">Hola, {{ $usuario->persona?->primer_nombre ?? 'docente' }}</h1>
            <p>Consulta tus aulas autorizadas y accede rápidamente a tus espacios académicos.</p>
        </div>
        <span class="campus-welcome__icon" aria-hidden="true"><i class="bi bi-person-workspace"></i></span>
    </section>

    <section class="campus-dashboard-summary" aria-labelledby="resumen-academico-title">
        <div class="campus-dashboard-section-heading">
            <div>
                <span>Resumen académico</span>
                <h2 id="resumen-academico-title">Tu actividad actual</h2>
            </div>
        </div>
        <div class="campus-dashboard-metrics">
            <article class="campus-dashboard-metric">
                <span class="campus-dashboard-metric__icon" aria-hidden="true"><i class="bi bi-journal-bookmark-fill"></i></span>
                <div>
                    <strong>{{ number_format($cantidadAulasActivas) }}</strong>
                    <span>{{ $cantidadAulasActivas === 1 ? 'Aula activa' : 'Aulas activas' }}</span>
                </div>
            </article>
            <article class="campus-dashboard-metric">
                <span class="campus-dashboard-metric__icon" aria-hidden="true"><i class="bi bi-people-fill"></i></span>
                <div>
                    <strong>{{ number_format($cantidadEstudiantesActivos) }}</strong>
                    <span>{{ $cantidadEstudiantesActivos === 1 ? 'Estudiante activo' : 'Estudiantes activos' }}</span>
                </div>
            </article>
        </div>
    </section>

    <section class="campus-dashboard-classrooms" aria-labelledby="mis-aulas-title">
        <div class="campus-dashboard-section-heading campus-dashboard-section-heading--actions">
            <div>
                <span>Acceso rápido</span>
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
                <p>Cuando tengas una asignación docente vigente y el aula correspondiente esté habilitada, aparecerá en este espacio.</p>
            </div>
        @else
            <div class="campus-aulas-grid campus-aulas-grid--dashboard">
                @foreach ($aulas as $aula)
                    <x-campus.aula-card :aula="$aula" />
                @endforeach
            </div>
        @endif
    </section>

    <section class="campus-module-panel" aria-labelledby="entregas-pendientes-title">
        <div class="campus-dashboard-section-heading campus-dashboard-section-heading--actions"><div><span>Seguimiento</span><h2 id="entregas-pendientes-title">Entregas pendientes de revisión</h2></div><a href="{{ route('campus.asignaciones') }}" class="campus-dashboard-see-all">Ver asignaciones <i class="bi bi-arrow-right"></i></a></div>
        @if($entregasPendientes->isEmpty())
            <div class="campus-empty-state campus-empty-state--dashboard"><span><i class="bi bi-check2-circle"></i></span><h2>No tienes entregas pendientes</h2><p>Las entregas enviadas que requieran revisión aparecerán aquí.</p></div>
        @else
            <div class="campus-calendar-upcoming">@foreach($entregasPendientes as $version)
                @php($tarea=$version->entrega->tarea)
                @php($aula=$tarea->actividad->contenido->seccion->aulaVirtual)
                <a class="campus-calendar-upcoming__item" href="{{ route('campus.aulas.tareas.show', [$aula,$tarea, 'version' => $version->id, 'pendientes' => 1]) }}#intento-{{ $version->id }}"><span class="campus-calendar-upcoming__date"><i class="bi bi-inbox"></i></span><span><small>{{ $aula->grupoHistorico?->nombre }} · {{ $version->entrega->matricula?->estudiante?->persona?->nombre_completo }}</small><strong>{{ $tarea->actividad->contenido->titulo }}</strong><em>Enviada {{ $version->enviada_at?->format('d/m/Y H:i') }}</em></span><i class="bi bi-chevron-right"></i></a>
            @endforeach</div>
        @endif
    </section>

    @if($anunciosRecientes->isNotEmpty())
        <section class="campus-module-panel" aria-labelledby="anuncios-recientes-title"><div class="campus-dashboard-section-heading"><div><span>Información reciente</span><h2 id="anuncios-recientes-title">Anuncios</h2></div></div><div class="campus-calendar-upcoming">@foreach($anunciosRecientes as $anuncio)<a class="campus-calendar-upcoming__item" href="{{ route('campus.aulas.contenidos',$anuncio->aula_virtual_id) }}#anuncio-{{ $anuncio->id }}"><span class="campus-calendar-upcoming__date"><i class="bi bi-megaphone"></i></span><span><small>{{ $anuncio->aulaVirtual?->grupoHistorico?->nombre }}</small><strong>{{ $anuncio->titulo }}</strong><em>{{ $anuncio->publicado_at?->format('d/m/Y H:i') }}</em></span><i class="bi bi-chevron-right"></i></a>@endforeach</div></section>
    @endif
@endsection
