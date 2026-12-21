@extends('layouts.campus')
@section('title', $evaluacion->actividad->contenido->titulo.' | Campus EDMA')
@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    @if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger campus-classroom-alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="campus-module-panel">
        <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">{{ str($evaluacion->actividad->categoria)->title() }}</span><h2>{{ $evaluacion->actividad->contenido->titulo }}</h2><p>{{ $evaluacion->actividad->contenido->descripcion }}</p></div><a class="btn btn-light" href="{{ route('campus.aulas.evaluaciones', $aula) }}">Volver</a></div>
        <div class="campus-task-meta"><span>{{ number_format((float)$evaluacion->actividad->puntos_maximos, 2) }} puntos</span><span>{{ $evaluacion->intentos_maximos }} intento(s)</span>@if($evaluacion->duracion_minutos)<span>{{ $evaluacion->duracion_minutos }} minutos</span>@endif @if($evaluacion->cierre_at)<span>Cierra {{ $evaluacion->cierre_at->format('d/m/Y H:i') }}</span>@endif</div>

        @if($esDocente)
            @if($puedeGestionar && !$evaluacion->congelada_at)
                <div class="campus-sections__heading"><div><h3>Preguntas</h3><p>La suma debe coincidir con los puntos máximos antes de publicar.</p></div><button class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#nuevaPregunta">Agregar pregunta</button></div>
            @endif
            <div class="campus-resource-grid">@forelse($evaluacion->preguntas->sortBy('orden') as $pregunta)<article class="campus-resource-card"><strong>{{ $pregunta->orden }}. {{ $pregunta->preguntaVersion->enunciado }}</strong><small>{{ str($pregunta->preguntaVersion->tipo)->replace('_',' ')->title() }} · {{ $pregunta->puntos_maximos }} puntos</small></article>@empty<div class="campus-empty-state"><p>Aún no hay preguntas.</p></div>@endforelse</div>
            @if($puedeGestionar)<form method="POST" action="{{ route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]) }}">@csrf @method('PATCH')<input type="hidden" name="estado" value="{{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'borrador' : 'publicado' }}"><button class="btn btn-outline-primary">{{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'Ocultar evaluación' : 'Publicar y congelar' }}</button></form>@endif
            @if($puedeGestionar && $evaluacion->modo_resultados === 'manual' && !$evaluacion->resultados_liberados_at)<form class="mt-2" method="POST" action="{{ route('campus.aulas.evaluaciones.resultados', [$aula, $evaluacion]) }}">@csrf @method('PATCH')<button class="btn btn-outline-primary">Liberar resultados</button></form>@endif
            <hr><h3>Intentos recibidos</h3>
            @forelse($intentos as $intento)<article class="campus-resource-card"><strong>{{ $intento->matricula?->estudiante?->persona?->nombre_completo ?? $intento->matricula?->codigo_matricula }}</strong><small>Intento {{ $intento->numero_intento }} · {{ str($intento->estado)->title() }} · {{ $intento->preguntas->whereNotNull('puntos_obtenidos')->sum('puntos_obtenidos') }} puntos revisados</small>
                @foreach($intento->preguntas->whereNull('puntos_obtenidos') as $respuesta)<form class="campus-form-grid" method="POST" action="{{ route('campus.aulas.evaluaciones.calificar', [$aula, $evaluacion, $respuesta]) }}">@csrf @method('PUT')<p class="campus-form-span">{{ $respuesta->respuesta_texto ?: 'Sin respuesta textual' }}</p><label>Puntos<input type="number" step="0.01" min="0" name="puntos_obtenidos" required></label><label>Motivo<input name="motivo" required></label><label class="campus-form-span">Retroalimentación<textarea name="retroalimentacion"></textarea></label><button class="campus-sections__submit">Guardar revisión</button></form>@endforeach
            </article>@empty<p>No hay intentos enviados.</p>@endforelse
        @else
            @php($activo = $intentos->firstWhere('estado','en_curso'))
            @if($activo)<a class="campus-sections__submit" href="{{ route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $activo]) }}">Continuar intento</a>@elseif($aula->estado === 'activa')<form method="POST" action="{{ route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]) }}">@csrf<button class="campus-sections__submit">Iniciar evaluación</button></form>@endif
            <h3>Mis intentos</h3>@forelse($intentos as $intento)<p>Intento {{ $intento->numero_intento }}: {{ str($intento->estado)->title() }}@if($intento->estado==='enviado' && $intento->preguntas->doesntContain(fn($pregunta) => $pregunta->puntos_obtenidos === null) && ($evaluacion->modo_resultados==='inmediato' || $evaluacion->resultados_liberados_at || ($evaluacion->modo_resultados==='despues_cierre' && $evaluacion->cierre_at?->isPast()))) · {{ $intento->preguntas->sum('puntos_obtenidos') }} puntos @elseif($intento->estado==='enviado') · Resultado pendiente de publicación o revisión @endif</p>@empty<p>Aún no has realizado intentos.</p>@endforelse
        @endif
    </section>

    @if($esDocente && $puedeGestionar && !$evaluacion->congelada_at)
    <div class="modal fade" id="nuevaPregunta" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content campus-section-modal"><form method="POST" action="{{ route('campus.aulas.evaluaciones.preguntas.store', [$aula, $evaluacion]) }}">@csrf
        <div class="modal-header"><h2 class="modal-title">Agregar pregunta</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body campus-form-grid">
        <label>Tipo<select name="tipo"><option value="seleccion_unica">Selección única</option><option value="seleccion_multiple">Selección múltiple</option><option value="verdadero_falso">Verdadero/falso</option><option value="respuesta_corta">Respuesta corta</option><option value="respuesta_abierta">Respuesta abierta</option></select></label><label>Calificación<select name="modo_calificacion"><option value="automatica">Automática</option><option value="manual">Manual</option></select></label>
        <label class="campus-form-span">Enunciado<textarea name="enunciado" required></textarea></label><label>Puntos<input type="number" name="puntos_maximos" step="0.01" min="0.01" required></label><label class="campus-check"><input type="checkbox" name="distingue_mayusculas" value="1"> Distinguir mayúsculas</label>
        <fieldset class="campus-form-span"><legend>Opciones (marca las correctas)</legend>@for($i=0;$i<5;$i++)<div class="input-group mb-2"><span class="input-group-text"><input type="checkbox" name="opciones[{{$i}}][es_correcta]" value="1"></span><input class="form-control" name="opciones[{{$i}}][texto]" placeholder="Opción {{ $i+1 }}"></div>@endfor</fieldset>
        <label class="campus-form-span">Respuestas cortas aceptadas (una por línea)<textarea id="respuestasTexto"></textarea></label><div id="respuestasInputs"></div>
        </div><div class="modal-footer"><button class="campus-sections__submit">Agregar</button></div></form></div></div></div>
    @endif
@endsection
@push('scripts')<script>document.querySelector('#nuevaPregunta form')?.addEventListener('submit',function(){const box=document.getElementById('respuestasInputs');box.innerHTML='';document.getElementById('respuestasTexto').value.split(/\r?\n/).filter(Boolean).forEach(v=>{const i=document.createElement('input');i.type='hidden';i.name='respuestas_aceptadas[]';i.value=v;box.appendChild(i);});});</script>@endpush
