@extends('layouts.campus')

@section('title', 'Evaluaciones | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    @if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger campus-classroom-alert"><strong>No fue posible completar la acción.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel">
        <div class="campus-sections__heading">
            <div><span class="campus-welcome__eyebrow">Trabajo académico</span><h2>Exámenes y quices</h2><p>Evaluaciones con tiempo e intentos controlados desde el servidor.</p></div>
            <div class="campus-inline-actions">
                <a class="btn btn-light" href="{{ route('campus.aulas.tareas', $aula) }}">Tareas</a>
                @if($puedeGestionar)<a class="campus-sections__create" href="{{ route('campus.aulas.evaluaciones.crear', $aula) }}"><i class="bi bi-plus-lg"></i> Nueva evaluación</a>@endif
            </div>
        </div>
        <div class="campus-resource-grid">
            @forelse($evaluaciones as $evaluacion)
                @php
                    $contenido = $evaluacion->actividad->contenido;
                @endphp
                <article class="campus-resource-card campus-task-card">
                    <div class="campus-resource-card__title"><i class="bi bi-ui-checks-grid"></i><div><h3>{{ $contenido->titulo }}</h3><small>{{ str($evaluacion->actividad->categoria)->replace('_', ' ')->title() }} @if($esDocente)· {{ $contenido->estado === 'publicado' ? 'Publicada' : 'Borrador' }}@endif</small></div></div>
                    <p>{{ str($contenido->descripcion)->limit(180) }}</p>
                    <div class="campus-task-meta"><span>{{ $evaluacion->preguntas->count() }} preguntas</span><span>{{ number_format((float)$evaluacion->actividad->puntos_maximos, 2) }} puntos</span>@if($evaluacion->duracion_minutos)<span>{{ $evaluacion->duracion_minutos }} min</span>@endif</div>
                    <a class="campus-resource-link" href="{{ route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]) }}">{{ $esDocente ? 'Configurar y revisar' : 'Ver evaluación' }} <i class="bi bi-arrow-right"></i></a>
                </article>
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-ui-checks-grid"></i></span><h2>No hay evaluaciones disponibles</h2><p>Las evaluaciones publicadas aparecerán aquí.</p></div>
            @endforelse
        </div>
    </section>

@endsection
