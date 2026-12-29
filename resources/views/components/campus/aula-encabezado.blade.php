@props(['aula', 'pagina' => 'inicio', 'puedeGestionar' => false])

@php
    $grupo = $aula->grupoHistorico;
    $nivel = $grupo?->nivelHistorico;
    $programa = $nivel?->programaHistorico;
    $periodo = $grupo?->periodoAcademicoHistorico;
    $servicioPortada = app(\App\Services\Campus\Aulas\GestionarPortadaAulaService::class);
    $portada = $servicioPortada->resolver($aula);
    $puedePersonalizar = \Illuminate\Support\Facades\Gate::forUser(auth('campus')->user())->allows('manageSections', $aula);
    $estadoEtiqueta = match ($aula->estado) {
        'preparacion' => 'Preparación',
        'activa' => 'Activa',
        'cerrada' => 'Cerrada',
        'archivada' => 'Archivada',
        default => str($aula->estado)->title(),
    };
@endphp

<nav class="campus-breadcrumb" aria-label="Ruta de navegación">
    <a href="{{ route('campus.aulas') }}">Mis aulas</a>
    <i class="bi bi-chevron-right" aria-hidden="true"></i>
    <span aria-current="page">{{ $grupo?->nombre ?? 'Aula' }}</span>
</nav>

<header @class(['campus-classroom-header', 'campus-classroom-header--personalizado' => $portada['personalizada']]) @if($portada['color']) style="--campus-classroom-color: {{ $portada['color'] }}" @endif>
    @if($portada['personalizada'] && $portada['imagen'])
        <img class="campus-classroom-header__image" data-campus-cover-image src="{{ $portada['imagen'] }}" alt="">
    @endif
    <div>
        <div class="campus-classroom-header__meta">
            <span>{{ $programa?->nombre ?? 'Programa no disponible' }}</span>
            <span class="campus-aula-status campus-aula-status--{{ $aula->estado }}">{{ $estadoEtiqueta }}</span>
        </div>
        <h1>{{ $grupo?->nombre ?? 'Grupo histórico' }}</h1>
        <p>{{ $nivel?->nombre ?? 'Nivel no disponible' }} · {{ $periodo?->nombre ?? 'Período no disponible' }}</p>
    </div>

    @if ($puedeGestionar || $puedePersonalizar)
    <div class="campus-classroom-header__actions">
        @if ($puedeGestionar)
        <span class="campus-classroom-header__role">
            <i class="bi bi-shield-check" aria-hidden="true"></i>
            Gestión docente habilitada
        </span>
        @endif
        @if ($puedePersonalizar)
            <button type="button" class="campus-classroom-header__customize" data-bs-toggle="modal" data-bs-target="#personalizarAulaModal"><i class="bi bi-palette" aria-hidden="true"></i> Personalizar aula</button>
        @endif
    </div>
    @endif
</header>

@if ($puedePersonalizar)
    <x-campus.aula-portada-modal :aula="$aula" :portada="$portada" />
@endif

<nav class="campus-classroom-nav" aria-label="Navegación del aula">
    <a href="{{ route('campus.aulas.show', $aula) }}" @class(['active' => $pagina === 'inicio']) @if ($pagina === 'inicio') aria-current="page" @endif>
        <i class="bi bi-house-door" aria-hidden="true"></i>
        <span>Inicio</span>
    </a>
    <a href="{{ route('campus.aulas.contenidos', $aula) }}" @class(['active' => $pagina === 'contenidos']) @if ($pagina === 'contenidos') aria-current="page" @endif>
        <i class="bi bi-layers" aria-hidden="true"></i>
        <span>Contenidos</span>
    </a>
    <a href="{{ route('campus.aulas.tareas', $aula) }}" @class(['active' => $pagina === 'asignaciones']) @if ($pagina === 'asignaciones') aria-current="page" @endif>
        <i class="bi bi-clipboard-check" aria-hidden="true"></i>
        <span>Asignaciones</span>
    </a>
    <a href="{{ route('campus.aulas.calificaciones', $aula) }}" @class(['active' => $pagina === 'calificaciones']) @if ($pagina === 'calificaciones') aria-current="page" @endif>
        <i class="bi bi-bar-chart" aria-hidden="true"></i>
        <span>Calificaciones</span>
    </a>
    <a href="{{ route('campus.aulas.asistencia', $aula) }}" @class(['active' => $pagina === 'asistencia']) @if ($pagina === 'asistencia') aria-current="page" @endif>
        <i class="bi bi-person-check" aria-hidden="true"></i>
        <span>Asistencia</span>
    </a>
    <a href="{{ route('campus.aulas.foros', $aula) }}" @class(['active' => $pagina === 'foros']) @if ($pagina === 'foros') aria-current="page" @endif>
        <i class="bi bi-chat-square-text" aria-hidden="true"></i>
        <span>Foros</span>
    </a>
</nav>
