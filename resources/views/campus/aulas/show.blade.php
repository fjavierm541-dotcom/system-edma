@extends('layouts.campus')

@php
    $grupo = $aula->grupoHistorico;
    $nivel = $grupo?->nivelHistorico;
    $programa = $nivel?->programaHistorico;
    $periodo = $grupo?->periodoAcademicoHistorico;
@endphp

@section('title', ($grupo?->nombre ?? 'Aula') . ' | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />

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

    <section class="campus-provisional" aria-labelledby="contenido-aula-title">
        <span class="campus-provisional__icon" aria-hidden="true"><i class="bi bi-layers"></i></span>
        <div>
            <h2 id="contenido-aula-title">Organización del aula</h2>
            <p>Consulta las secciones organizadas para este grupo desde la opción Contenidos.</p>
        </div>
    </section>
@endsection
