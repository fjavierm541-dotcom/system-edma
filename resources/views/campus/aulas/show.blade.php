@extends('layouts.campus')

@php
    $grupo = $aula->grupoHistorico;
    $nivel = $grupo?->nivelHistorico;
    $programa = $nivel?->programaHistorico;
    $periodo = $grupo?->periodoAcademicoHistorico;
    $estadoEtiqueta = match ($aula->estado) {
        'preparacion' => 'Preparación',
        'activa' => 'Activa',
        'cerrada' => 'Cerrada',
        'archivada' => 'Archivada',
        default => str($aula->estado)->title(),
    };
@endphp

@section('title', ($grupo?->nombre ?? 'Aula') . ' | Campus EDMA')

@section('content')
    <nav class="campus-breadcrumb" aria-label="Ruta de navegación">
        <a href="{{ route('campus.aulas') }}">Mis aulas</a>
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
        <span aria-current="page">{{ $grupo?->nombre ?? 'Aula' }}</span>
    </nav>

    <header class="campus-classroom-header">
        <div>
            <div class="campus-classroom-header__meta">
                <span>{{ $programa?->nombre ?? 'Programa no disponible' }}</span>
                <span class="campus-aula-status campus-aula-status--{{ $aula->estado }}">{{ $estadoEtiqueta }}</span>
            </div>
            <h1>{{ $grupo?->nombre ?? 'Grupo histórico' }}</h1>
            <p>{{ $nivel?->nombre ?? 'Nivel no disponible' }} · {{ $periodo?->nombre ?? 'Período no disponible' }}</p>
        </div>

        @if ($puedeGestionar)
            <span class="campus-classroom-header__role">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                Gestión docente habilitada
            </span>
        @endif
    </header>

    <section class="campus-classroom-summary" aria-labelledby="resumen-aula-title">
        <div>
            <span class="campus-classroom-summary__icon" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
            <div>
                <h2 id="resumen-aula-title">Información del aula</h2>
                <p>Este espacio presenta la información académica general del grupo.</p>
            </div>
        </div>

        <dl>
            <div><dt>Programa</dt><dd>{{ $programa?->nombre ?? 'No disponible' }}</dd></div>
            <div><dt>Nivel</dt><dd>{{ $nivel?->nombre ?? 'No disponible' }}</dd></div>
            <div><dt>Grupo</dt><dd>{{ $grupo?->nombre ?? 'No disponible' }}</dd></div>
            <div><dt>Período</dt><dd>{{ $periodo?->nombre ?? 'No disponible' }}</dd></div>
        </dl>
    </section>

    <section class="campus-provisional" aria-labelledby="contenido-pendiente-title">
        <span class="campus-provisional__icon" aria-hidden="true"><i class="bi bi-layers"></i></span>
        <div>
            <h2 id="contenido-pendiente-title">Contenido del aula</h2>
            <p>Los recursos y actividades se incorporarán en las siguientes etapas del Campus EDMA.</p>
        </div>
    </section>
@endsection
