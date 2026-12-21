@extends('layouts.campus')

@section('title', 'Evaluaciones | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    @if(session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger campus-classroom-alert"><strong>No fue posible completar la acción.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel">
        <div class="campus-sections__heading">
            <div><span class="campus-welcome__eyebrow">Trabajo académico</span><h2>Exámenes y quices</h2><p>Evaluaciones con tiempo e intentos controlados desde el servidor.</p></div>
            <div class="campus-inline-actions">
                <a class="btn btn-light" href="{{ route('campus.aulas.tareas', $aula) }}">Tareas</a>
                @if($puedeGestionar)<button type="button" class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearEvaluacion"><i class="bi bi-plus-lg"></i> Nueva evaluación</button>@endif
            </div>
        </div>
        <div class="campus-resource-grid">
            @forelse($evaluaciones as $evaluacion)
                @php
                    $contenido = $evaluacion->actividad->contenido;
                @endphp
                <article class="campus-resource-card campus-task-card">
                    <div class="campus-resource-card__title"><i class="bi bi-ui-checks-grid"></i><div><h3>{{ $contenido->titulo }}</h3><small>{{ str($evaluacion->actividad->categoria)->replace('_', ' ')->title() }} @if($esDocente)· {{ $contenido->estado === 'publicado' ? 'Publicada' : 'Borrador' }}@endif</small></div></div>
                    <p>{{ str($contenido->descripcion)->limit(180) }}</p>
                    <div class="campus-task-meta"><span>{{ $evaluacion->preguntas->count() }} preguntas</span><span>{{ number_format((float)$evaluacion->actividad->puntos_maximos, 2) }} puntos</span>@if($evaluacion->duracion_minutos)<span>{{ $evaluacion->duracion_minutos }} min</span>@endif</div>
                    <a class="campus-resource-link" href="{{ route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]) }}">{{ $esDocente ? 'Configurar y revisar' : 'Ver evaluación' }} <i class="bi bi-arrow-right"></i></a>
                </article>
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-ui-checks-grid"></i></span><h2>No hay evaluaciones disponibles</h2><p>Las evaluaciones publicadas aparecerán aquí.</p></div>
            @endforelse
        </div>
    </section>

    @if($puedeGestionar)
        <div class="modal fade" id="crearEvaluacion" tabindex="-1" aria-labelledby="crearEvaluacionTitulo" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content campus-section-modal">
            <form id="crearEvaluacionForm" method="POST" action="{{ route('campus.aulas.evaluaciones.store', [$aula, $secciones->first()?->id]) }}">@csrf
                <div class="modal-header"><div><span class="campus-welcome__eyebrow">Configuración inicial</span><h2 class="modal-title" id="crearEvaluacionTitulo">Nueva evaluación</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body campus-form-grid">
                    <div class="alert alert-info campus-form-span mb-0"><i class="bi bi-info-circle"></i> La evaluación se creará como borrador. Podrás agregar y revisar las preguntas antes de publicarla y congelarla.</div>
                    <label class="campus-form-span">Sección<select id="crearEvaluacionSeccion">@foreach($secciones as $seccion)<option value="{{ route('campus.aulas.evaluaciones.store', [$aula, $seccion]) }}">{{ $seccion->titulo }}</option>@endforeach</select></label>
                    <label class="campus-form-span">Título<input name="titulo" maxlength="200" required></label>
                    <label class="campus-form-span">Instrucciones para el estudiante<textarea name="descripcion" rows="4" placeholder="Explica cómo debe completar la evaluación"></textarea></label>
                    <label>Tipo<select name="categoria"><option value="examen">Examen</option><option value="quiz">Quiz</option><option value="prueba">Prueba</option><option value="recuperacion">Recuperación</option><option value="reposicion">Reposición</option></select></label>
                    <label>Puntos máximos<input type="number" name="puntos_maximos" min="0.01" step="0.01" required></label>
                    <label>Bloque<select name="aula_bloque_calificacion_id"><option value="">Sin bloque</option>@foreach($bloques as $bloque)<option value="{{ $bloque->id }}">{{ $bloque->titulo }}</option>@endforeach</select></label>
                    <label>Duración (min)<input type="number" name="duracion_minutos" min="1" max="1440"></label>
                    <label>Disponible desde<input type="datetime-local" name="disponible_desde"></label><label>Cierre<input type="datetime-local" name="cierre_at"></label>
                    <label>Intentos<input type="number" name="intentos_maximos" value="1" min="1" max="20" required></label>
                    <label>Método<select name="metodo_calificacion_intentos"><option value="mejor">Mejor</option><option value="primero">Primero</option><option value="ultimo">Último</option><option value="promedio">Promedio</option></select></label>
                    <label>Navegación<select name="navegacion"><option value="libre">Libre</option><option value="secuencial">Secuencial</option></select></label>
                    <label>Resultados<select name="modo_resultados"><option value="despues_cierre">Después del cierre</option><option value="inmediato">Inmediatos</option><option value="manual">Liberación manual</option></select></label>
                    <div><label class="campus-check"><input type="checkbox" name="barajar_preguntas" value="1"> Barajar preguntas</label><label class="campus-check"><input type="checkbox" name="barajar_opciones" value="1"> Barajar opciones</label></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear borrador</button></div>
            </form>
        </div></div></div>
    @endif
@endsection

@push('scripts')<script>document.getElementById('crearEvaluacionSeccion')?.addEventListener('change',function(){document.getElementById('crearEvaluacionForm').action=this.value;});</script>@endpush
