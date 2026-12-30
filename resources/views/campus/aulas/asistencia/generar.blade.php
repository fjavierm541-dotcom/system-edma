@extends('layouts.campus')
@section('title', 'Generar sesiones | Campus EDMA')
@section('content')
<x-campus.aula-encabezado :aula="$aula" pagina="asistencia" :puede-gestionar="true" />
<section class="campus-module-panel">
    <h2>Generar sesiones</h2>
    <p>{{ $datos['desde'] }} al {{ $datos['hasta'] }} · {{ config('app.timezone') }}</p>
    <p>Disponibles: {{ $opciones->where('existente',false)->count() }} · Existentes o superpuestas: {{ $opciones->where('existente',true)->count() }}</p>
    <form method="post" action="{{ route('campus.aulas.asistencia.generar',$aula) }}">
        @csrf
        <input type="hidden" name="desde" value="{{ $datos['desde'] }}">
        <input type="hidden" name="hasta" value="{{ $datos['hasta'] }}">
        <p>Desmarca los días sin clase. La asistencia queda pendiente.</p>
        @forelse($opciones as $clave=>$opcion)
            <label class="d-block border-bottom py-2">
                <input type="checkbox" name="sesiones[]" value="{{ $clave }}" @disabled($opcion['existente']) @checked(!$opcion['existente'])>
                {{ substr($opcion['inicio_at'],0,16) }} – {{ substr($opcion['fin_at'],11,5) }}
                @if($opcion['existente']) · Ocupada, se omitirá @endif
            </label>
        @empty
            <p>No hay horarios activos para estas fechas.</p>
        @endforelse
        <div class="d-flex gap-2 flex-wrap mt-3">
            @if($opciones->contains('existente',false))
                <button name="accion" value="confirmar" class="btn btn-primary">Confirmar creación (<output>{{ $opciones->where('existente',false)->count() }}</output>)</button>
            @endif
            <a class="btn btn-outline-secondary" href="{{ route('campus.aulas.asistencia',$aula) }}">Volver</a>
        </div>
    </form>
</section>
<script>
const opciones = document.querySelectorAll('input[name="sesiones[]"]:enabled');
opciones.forEach(opcion => opcion.addEventListener('change', () => {
    const boton = opcion.form.querySelector('button[value="confirmar"]');
    const cantidad = [...opciones].filter(item => item.checked).length;
    boton.querySelector('output').textContent = cantidad;
    boton.disabled = cantidad === 0;
}));
</script>
@endsection
