@extends('layouts.campus')
@section('title', 'Intento de evaluación | Campus EDMA')
@section('content')
<x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" />
@if($errors->any())<div class="alert alert-danger campus-classroom-alert">{{ $errors->first() }}</div>@endif
@if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
<section class="campus-module-panel">
    <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Intento {{ $intento->numero_intento }}</span><h2>{{ $evaluacion->actividad->contenido->titulo }}</h2></div><div class="campus-classroom-header__role" role="timer" data-evaluation-timer data-expires="{{ $intento->vence_at->toIso8601String() }}">Tiempo restante: <strong>--:--</strong></div></div>
    @foreach($intento->preguntas as $respuesta)
        @php($version=$respuesta->evaluacionPregunta->preguntaVersion)
        <article class="campus-resource-card mb-3"><form method="POST" action="{{ route('campus.aulas.evaluaciones.respuestas.guardar', [$aula,$evaluacion,$intento,$respuesta]) }}">@csrf @method('PUT')<input type="hidden" name="revision_respuesta" value="{{ $respuesta->revision_respuesta }}"><h3>{{ $respuesta->orden }}. {{ $version->enunciado }}</h3><small>{{ $respuesta->evaluacionPregunta->puntos_maximos }} puntos</small>
            @if(in_array($version->tipo,['seleccion_unica','verdadero_falso'])) @foreach($respuesta->opciones as $opcion)<label class="campus-check"><input type="radio" name="opciones[]" value="{{ $opcion->aula_pregunta_opcion_id }}" @checked($opcion->seleccionada)> {{ $opcion->preguntaOpcion->texto }}</label>@endforeach
            @elseif($version->tipo==='seleccion_multiple') @foreach($respuesta->opciones as $opcion)<label class="campus-check"><input type="checkbox" name="opciones[]" value="{{ $opcion->aula_pregunta_opcion_id }}" @checked($opcion->seleccionada)> {{ $opcion->preguntaOpcion->texto }}</label>@endforeach
            @else <textarea class="form-control my-3" name="respuesta_texto" rows="4">{{ $respuesta->respuesta_texto }}</textarea>@endif
            <button class="btn btn-outline-primary">Guardar respuesta</button></form></article>
    @endforeach
    <form method="POST" action="{{ route('campus.aulas.evaluaciones.finalizar', [$aula,$evaluacion,$intento]) }}" onsubmit="return confirm('¿Finalizar y enviar la evaluación?')">@csrf<button class="campus-sections__submit">Finalizar evaluación</button></form>
</section>
@endsection
@push('scripts')<script>(()=>{const el=document.querySelector('[data-evaluation-timer]');if(!el)return;const end=new Date(el.dataset.expires).getTime();const draw=()=>{const seconds=Math.max(0,Math.floor((end-Date.now())/1000));el.querySelector('strong').textContent=`${Math.floor(seconds/60)}:${String(seconds%60).padStart(2,'0')}`;if(seconds===0)location.reload();};draw();setInterval(draw,1000);})();</script>@endpush
