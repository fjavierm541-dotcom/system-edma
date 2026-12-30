@extends('layouts.campus')
@section('title', 'Asistencia | Campus EDMA')
@section('content')
<x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
@if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger campus-classroom-alert">{{ $errors->first() }}</div>@endif
<section class="campus-module-panel">
    <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Seguimiento del aula</span><h2>Asistencia</h2><p>{{ $esDocente ? 'Registra y consulta las sesiones de clase.' : 'Consulta tu registro individual de asistencia.' }}</p></div>@if($puedeGestionar)
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#generar" aria-controls="generar" aria-expanded="false">Generar sesiones</button>
            <button class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#nuevaSesion"><i class="bi bi-plus-lg"></i> Nueva sesión</button>
        </div>
    @endif</div>
    @if($puedeGestionar)
        <form class="collapse mt-3" id="generar" method="post" action="{{ route('campus.aulas.asistencia.generar', $aula) }}">
            @csrf
            <div class="d-flex flex-wrap align-items-end gap-2">
                @foreach(['desde'=>'Desde','hasta'=>'Hasta'] as $campo=>$titulo)
                    <label>{{ $titulo }}<input class="form-control" type="date" name="{{ $campo }}" min="{{ $aula->grupoHistorico->fecha_inicio?->toDateString() }}" max="{{ $aula->grupoHistorico->fecha_fin?->toDateString() }}" required></label>
                @endforeach
                <button class="btn btn-primary" name="accion" value="consultar">Previsualizar</button>
            </div>
        </form>
    @endif
    @if(!$esDocente && $resumen)
        <div class="campus-task-meta"><span>Sesiones registradas: {{ $resumen['sesiones'] }}</span><span>Presencias y tardanzas: {{ $resumen['presentes'] }}</span><span>Ausencias: {{ $resumen['ausencias'] }}</span>@if($resumen['porcentaje']!==null)<span>Asistencia: {{ $resumen['porcentaje'] }}%</span>@endif</div>
    @endif
    <div class="campus-resource-grid">@forelse($sesiones as $sesion)<article class="campus-resource-card"><div class="campus-resource-card__title"><i class="bi bi-calendar-check"></i><div><h3>{{ $sesion->inicio_at->format('d/m/Y H:i') }}</h3><small>{{ str($sesion->estado)->title() }}</small></div></div><p>Hasta {{ $sesion->fin_at->format('H:i') }} @if($esDocente)· {{ $sesion->asistencias_count }} estudiantes · {{ $sesion->pendientes_count }} pendientes @endif</p><a class="campus-resource-link" href="{{ route('campus.aulas.asistencia.show',[$aula,$sesion]) }}">Ver registro <i class="bi bi-arrow-right"></i></a></article>@empty<div class="campus-empty-state"><span><i class="bi bi-person-check"></i></span><h2>No hay sesiones disponibles</h2><p>Las sesiones de asistencia aparecerán aquí.</p></div>@endforelse</div>
</section>
@if($puedeGestionar)<div class="modal fade" id="nuevaSesion" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal"><form method="POST" action="{{ route('campus.aulas.asistencia.store',$aula) }}">@csrf<div class="modal-header"><h2 class="modal-title">Nueva sesión</h2><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body campus-form-grid"><label>Inicio<input type="datetime-local" name="inicio_at" required></label><label>Fin<input type="datetime-local" name="fin_at" required></label><label class="campus-form-span">Observaciones<textarea name="observaciones"></textarea></label></div><div class="modal-footer"><button class="campus-sections__submit">Crear sesión</button></div></form></div></div></div>@endif
@endsection
