@extends('layouts.portal')

@section('title', 'Detalle de aula virtual | Portal EDMA')
@section('page-title', 'Detalle de aula virtual')
@php($grupo = $aula->grupoHistorico)

@section('page-header')
    <div class="portal-page-heading">
        <div><span class="portal-page-eyebrow">Gestión académica · Aulas virtuales</span><h1>{{ $grupo?->nombre ?? 'Aula histórica' }}</h1><p>{{ $grupo?->codigo }} · {{ $grupo?->nivelHistorico?->programaHistorico?->nombre }} · {{ $grupo?->nivelHistorico?->nombre }}</p></div>
        <div class="portal-page-actions">
            <a href="{{ route('portal.aulas-virtuales.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Aulas virtuales</a>
            @if($grupo && !$grupo->trashed())<a href="{{ route('portal.grupos.show', $grupo) }}" class="btn portal-btn-primary"><i class="bi bi-people" aria-hidden="true"></i> Ver grupo académico</a>@endif
        </div>
    </div>
@endsection

@section('content')
    <section class="portal-card portal-detail-card">
        <div class="portal-card-header portal-card-header-responsive"><div><h2>Información académica</h2><p>Estado del aula y del grupo asociado.</p></div><span @class(['portal-status-badge', 'portal-status-active' => $aula->estado === 'activa', 'portal-status-inactive' => $aula->estado !== 'activa'])><span></span>{{ $estados[$aula->estado] ?? $aula->estado }}</span></div>
        <div class="portal-detail-grid p-3">
            <div class="portal-detail-item"><span>Programa</span><strong>{{ $grupo?->nivelHistorico?->programaHistorico?->nombre ?? 'No disponible' }}</strong></div>
            <div class="portal-detail-item"><span>Nivel</span><strong>{{ $grupo?->nivelHistorico?->nombre ?? 'No disponible' }}</strong></div>
            <div class="portal-detail-item"><span>Grupo</span><strong>{{ $grupo?->codigo }} · {{ $grupo?->nombre }}</strong>@if($grupo?->trashed())<small>Grupo histórico</small>@endif</div>
            <div class="portal-detail-item"><span>Período académico</span><strong>{{ $grupo?->periodoAcademicoHistorico?->nombre ?? 'No disponible' }}</strong></div>
            <div class="portal-detail-item"><span>Inicio previsto</span><strong>{{ $grupo?->fecha_inicio?->format('d/m/Y') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Fin de clases</span><strong>{{ $grupo?->fecha_fin?->format('d/m/Y') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Activada</span><strong>{{ $aula->activada_at?->format('d/m/Y H:i') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Cerrada</span><strong>{{ $aula->cerrada_at?->format('d/m/Y H:i') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Consulta estudiantil hasta</span><strong>{{ $aula->acceso_estudiantes_hasta?->format('d/m/Y H:i') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Archivada</span><strong>{{ $aula->archivada_at?->format('d/m/Y H:i') ?? '—' }}</strong></div>
            <div class="portal-detail-item"><span>Estudiantes con matrícula activa</span><strong>{{ $aula->estudiantes_activos }}</strong></div>
            <div class="portal-detail-item portal-detail-item-full"><span>Asignaciones docentes</span>@include('portal.aulas-virtuales.partials.docentes', ['asignaciones' => $grupo?->docentes ?? collect()])</div>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <section class="portal-card h-100" aria-labelledby="resumen-contenido">
                <div class="portal-card-header"><div><h2 id="resumen-contenido">Contenido registrado</h2><p>Cantidades de contenidos vigentes, incluidos los borradores.</p></div></div>
                <div class="row row-cols-1 row-cols-sm-3 g-2 p-3">
                    @foreach(['material' => 'Materiales', 'tarea' => 'Tareas', 'evaluacion' => 'Evaluaciones'] as $tipo => $etiqueta)
                        <div class="col"><article class="portal-summary-card p-3 h-100"><div><span>{{ $etiqueta }}</span><strong>{{ (int) $conteos->get($tipo, 0) }}</strong></div></article></div>
                    @endforeach
                </div>
            </section>
        </div>
        <div class="col-12 col-lg-5">
            <section class="portal-card h-100" aria-labelledby="portada-supervision">
                <div class="portal-card-header"><div><h2 id="portada-supervision">Portada del aula</h2><p>Apariencia seleccionada por el docente.</p></div></div>
                <div class="p-3 d-flex align-items-center gap-3">
                    @if($portada['imagen'])
                        <img src="{{ $portada['imagen'] }}" alt="" width="120" height="72" class="rounded" style="object-fit:cover;max-width:40%">
                    @elseif($portada['color'])
                        <span class="rounded d-inline-block flex-shrink-0" style="width:72px;height:52px;background-color:{{ $portada['color'] }}" aria-hidden="true"></span>
                    @else
                        <div class="portal-summary-icon"><i class="bi bi-image" aria-hidden="true"></i></div>
                    @endif
                    <strong>{{ $portada['nombre'] }}</strong>
                </div>
            </section>
        </div>
    </div>
@endsection
