@extends('layouts.campus')
@section('title','Registro de asistencia | Campus EDMA')
@section('content')
<x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
@if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger campus-classroom-alert">{{ $errors->first() }}</div>@endif
<section class="campus-module-panel"><div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">{{ str($sesion->estado)->title() }}</span><h2>{{ $sesion->inicio_at->format('d/m/Y H:i') }} – {{ $sesion->fin_at->format('H:i') }}</h2><p>{{ $sesion->observaciones }}</p></div><a class="btn btn-light" href="{{ route('campus.aulas.asistencia',$aula) }}">Volver</a></div>
@if($esDocente && $puedeGestionar && $sesion->estado!=='cancelada')
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <button class="btn btn-outline-primary" type="button" id="marcarPresentes">Marcar pendientes como presentes</button>
    <output id="resumenAsistencia" class="small" aria-live="polite"></output>
</div>
@push('styles')
    <style>
        #registroAsistencia select { min-width: 12rem; }
        @media (max-width: 767px) {
            #registroAsistencia :is(table, tbody, tr, td) { display: block; }
            #registroAsistencia tr { padding: .75rem 0; border-bottom: 1px solid var(--campus-border); }
            #registroAsistencia td { border: none; padding: .25rem 0; overflow-wrap: anywhere; }
            #registroAsistencia td:first-child { font-weight: 600; }
            #registroAsistencia select { min-width: 0; }
            #registroAsistencia thead { display: none; }
        }
    </style>
@endpush
<form id="registroAsistencia" method="POST" action="{{ route('campus.aulas.asistencia.registrar',[$aula,$sesion]) }}">@csrf @method('PUT')<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Estudiante</th><th>Estado</th><th>Observaciones / justificación</th></tr></thead><tbody>@foreach($sesion->asistencias as $asistencia)<tr><td>{{ $asistencia->matricula?->estudiante?->persona?->nombre_completo ?? $asistencia->matricula?->codigo_matricula }}</td><td><select aria-label="Estado de asistencia" class="form-select" name="asistencias[{{$asistencia->id}}][estado]">@foreach(['pendiente'=>'Pendiente','presente'=>'Presente','ausente'=>'Ausente','tardanza'=>'Tardanza','ausente_justificada'=>'Ausencia justificada'] as $valor=>$etiqueta)<option value="{{$valor}}" @selected(old('asistencias.'.$asistencia->id.'.estado', $asistencia->estado) === $valor)>{{$etiqueta}}</option>@endforeach</select></td><td><label class="d-md-none small">Observaciones / justificación</label><input aria-label="Observaciones o justificación" class="form-control" name="asistencias[{{$asistencia->id}}][observaciones]" value="{{ old('asistencias.'.$asistencia->id.'.observaciones', $asistencia->observaciones) }}"></td></tr>@endforeach</tbody></table></div><label>Motivo del registro o edición<input class="form-control" name="motivo" required maxlength="2000" value="{{ old('motivo') }}"></label><button class="campus-sections__submit mt-3">Guardar asistencia</button></form>
@push('scripts')
<script>
    (() => {
        const registro = document.getElementById('registroAsistencia');
        const estados = [...registro.querySelectorAll('select')];
        const boton = document.getElementById('marcarPresentes');
        function actualizar() {
            const totales = new Map(Array.from(estados[0]?.options ?? []).map(opcion => [opcion.text, 0]));
            for (const estado of estados) {
                const nombre = estado.selectedOptions[0].text;
                totales.set(nombre, totales.get(nombre) + 1);
            }
            document.getElementById('resumenAsistencia').textContent = [...totales]
                .map(([nombre, total]) => nombre + ': ' + total).join(' · ');
            boton.disabled = !estados.some(estado => estado.value === 'pendiente');
        }
        registro.addEventListener('change', actualizar);
        boton.addEventListener('click', () => {
            for (const estado of estados) {
                if (estado.value === 'pendiente') estado.value = 'presente';
            }
            actualizar();
        });
        actualizar();
    })();
</script>
@endpush
<form class="mt-3" method="POST" action="{{ route('campus.aulas.asistencia.cancelar',[$aula,$sesion]) }}">@csrf @method('PATCH')<div class="input-group"><input class="form-control" name="motivo" required placeholder="Motivo de cancelación"><button class="btn btn-outline-danger">Cancelar sesión</button></div></form>
@else
<div class="campus-resource-grid">@forelse($sesion->asistencias as $asistencia)<article class="campus-resource-card"><strong>{{ $esDocente ? ($asistencia->matricula?->estudiante?->persona?->nombre_completo ?? 'Estudiante') : 'Mi asistencia' }}</strong><p>{{ str($asistencia->estado)->replace('_',' ')->title() }}</p>@if($asistencia->observaciones)<small>{{ $asistencia->observaciones }}</small>@endif</article>@empty<div class="campus-empty-state"><p>No hay registros disponibles.</p></div>@endforelse</div>
@endif
</section>
@endsection
