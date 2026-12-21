@extends('layouts.campus')
@section('title','Registro de asistencia | Campus EDMA')
@section('content')
<x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
@if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger campus-classroom-alert">{{ $errors->first() }}</div>@endif
<section class="campus-module-panel"><div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">{{ str($sesion->estado)->title() }}</span><h2>{{ $sesion->inicio_at->format('d/m/Y H:i') }} – {{ $sesion->fin_at->format('H:i') }}</h2><p>{{ $sesion->observaciones }}</p></div><a class="btn btn-light" href="{{ route('campus.aulas.asistencia',$aula) }}">Volver</a></div>
@if($esDocente && $puedeGestionar && $sesion->estado!=='cancelada')
<form method="POST" action="{{ route('campus.aulas.asistencia.registrar',[$aula,$sesion]) }}">@csrf @method('PUT')<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Estudiante</th><th>Estado</th><th>Observaciones / justificación</th></tr></thead><tbody>@foreach($sesion->asistencias as $asistencia)<tr><td>{{ $asistencia->matricula?->estudiante?->persona?->nombre_completo ?? $asistencia->matricula?->codigo_matricula }}</td><td><select class="form-select" name="asistencias[{{$asistencia->id}}][estado]">@foreach(['pendiente'=>'Pendiente','presente'=>'Presente','ausente'=>'Ausente','tardanza'=>'Tardanza','ausente_justificada'=>'Ausencia justificada'] as $valor=>$etiqueta)<option value="{{$valor}}" @selected($asistencia->estado===$valor)>{{$etiqueta}}</option>@endforeach</select></td><td><input class="form-control" name="asistencias[{{$asistencia->id}}][observaciones]" value="{{$asistencia->observaciones}}"></td></tr>@endforeach</tbody></table></div><label>Motivo del registro o edición<input class="form-control" name="motivo" required maxlength="2000"></label><button class="campus-sections__submit mt-3">Guardar asistencia</button></form>
<form class="mt-3" method="POST" action="{{ route('campus.aulas.asistencia.cancelar',[$aula,$sesion]) }}">@csrf @method('PATCH')<div class="input-group"><input class="form-control" name="motivo" required placeholder="Motivo de cancelación"><button class="btn btn-outline-danger">Cancelar sesión</button></div></form>
@else
<div class="campus-resource-grid">@forelse($sesion->asistencias as $asistencia)<article class="campus-resource-card"><strong>{{ $esDocente ? ($asistencia->matricula?->estudiante?->persona?->nombre_completo ?? 'Estudiante') : 'Mi asistencia' }}</strong><p>{{ str($asistencia->estado)->replace('_',' ')->title() }}</p>@if($asistencia->observaciones)<small>{{ $asistencia->observaciones }}</small>@endif</article>@empty<div class="campus-empty-state"><p>No hay registros disponibles.</p></div>@endforelse</div>
@endif
</section>
@endsection
