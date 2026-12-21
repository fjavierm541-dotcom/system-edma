@extends('layouts.campus')

@section('title', 'Asignaciones | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    @if (session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger campus-classroom-alert"><strong>No fue posible completar la acción.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel">
        <div class="campus-sections__heading">
            <div><span class="campus-welcome__eyebrow">Trabajo académico</span><h2>Asignaciones</h2><p>Consulta instrucciones, fechas y entregas de cada tarea.</p></div>
            <div class="campus-inline-actions">
                <a class="btn btn-light" href="{{ route('campus.aulas.evaluaciones', $aula) }}"><i class="bi bi-ui-checks-grid"></i> Exámenes y quices</a>
                @if ($puedeGestionar)<button class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearTarea"><i class="bi bi-plus-lg"></i> Nueva tarea</button>@endif
            </div>
        </div>
        <div class="campus-resource-grid">
            @forelse ($tareas as $tarea)
                @php $contenido = $tarea->actividad->contenido; @endphp
                <article class="campus-resource-card campus-task-card">
                    <div class="campus-resource-card__title"><i class="bi bi-clipboard-check"></i><div><h3>{{ $contenido->titulo }}</h3><small>{{ $contenido->seccion->titulo }}@if($esDocente) · {{ $contenido->estado === 'publicado' ? 'Publicada' : 'Borrador' }}@endif</small></div></div>
                    <p>{{ str($contenido->descripcion)->limit(180) }}</p>
                    <div class="campus-task-meta">
                        @if($tarea->fecha_limite)<span><i class="bi bi-calendar-event"></i> Entrega: {{ $tarea->fecha_limite->format('d/m/Y H:i') }}</span>@endif
                        <span>{{ $tarea->actividad->puntos_maximos !== null ? number_format((float) $tarea->actividad->puntos_maximos, 2).' puntos' : 'Práctica sin puntos' }}</span>
                    </div>
                    <a class="campus-resource-link" href="{{ route('campus.aulas.tareas.show', [$aula, $tarea]) }}">{{ $esDocente ? 'Revisar tarea' : 'Ver y entregar' }} <i class="bi bi-arrow-right"></i></a>
                    @if ($puedeGestionar)
                        <div class="campus-inline-actions">
                            <button class="btn btn-sm btn-light" type="button" data-bs-toggle="modal" data-bs-target="#editarTarea{{ $tarea->id }}">Editar</button>
                            <form method="POST" action="{{ route('campus.aulas.tareas.estado', [$aula, $tarea]) }}">
                                @csrf @method('PATCH')<input type="hidden" name="estado" value="{{ $contenido->estado === 'publicado' ? 'borrador' : 'publicado' }}">
                                <button class="btn btn-sm btn-outline-primary">{{ $contenido->estado === 'publicado' ? 'Ocultar' : 'Publicar' }}</button>
                            </form>
                        </div>
                        <div class="modal fade" id="editarTarea{{ $tarea->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content campus-section-modal">
                            <form method="POST" action="{{ route('campus.aulas.tareas.update', [$aula, $contenido->seccion, $tarea]) }}">@csrf @method('PUT')
                                <div class="modal-header"><h2 class="modal-title">Editar tarea</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                <div class="modal-body campus-form-grid">
                                    <label class="campus-form-span">Título<input name="titulo" value="{{ $contenido->titulo }}" maxlength="200" required></label>
                                    <label class="campus-form-span">Instrucciones<textarea name="descripcion" rows="5" required>{{ $contenido->descripcion }}</textarea></label>
                                    <label>Puntos máximos<input type="number" name="puntos_maximos" min="0.01" step="0.01" value="{{ $tarea->actividad->puntos_maximos }}"></label>
                                    <label>Bloque<select name="aula_bloque_calificacion_id"><option value="">Sin bloque</option>@foreach($bloques as $bloque)<option value="{{ $bloque->id }}" @selected($tarea->actividad->aula_bloque_calificacion_id === $bloque->id)>{{ $bloque->titulo }}</option>@endforeach</select></label>
                                    <label>Disponible desde<input type="datetime-local" name="disponible_desde" value="{{ $tarea->disponible_desde?->format('Y-m-d\TH:i') }}"></label>
                                    <label>Fecha límite<input type="datetime-local" name="fecha_limite" value="{{ $tarea->fecha_limite?->format('Y-m-d\TH:i') }}"></label>
                                    <label>Cierre<input type="datetime-local" name="cierre_entregas" value="{{ $tarea->cierre_entregas?->format('Y-m-d\TH:i') }}"></label>
                                    <label>Intentos<input type="number" name="intentos_maximos" min="1" value="{{ $tarea->intentos_maximos }}"></label>
                                    <label>Método<select name="metodo_calificacion_intentos">@foreach(['mejor'=>'Mejor intento','primero'=>'Primero','ultimo'=>'Último','promedio'=>'Promedio'] as $valor=>$etiqueta)<option value="{{ $valor }}" @selected($tarea->metodo_calificacion_intentos === $valor)>{{ $etiqueta }}</option>@endforeach</select></label>
                                    <div><label class="campus-check"><input type="checkbox" name="permite_tardias" value="1" @checked($tarea->permite_tardias)> Permitir tardías</label><label class="campus-check"><input type="checkbox" name="permite_reenvio" value="1" @checked($tarea->permite_reenvio)> Permitir reenvío</label></div>
                                    <fieldset class="campus-form-span"><legend>Modalidades</legend><div class="campus-option-grid">@foreach(['documento'=>'Documento','imagen'=>'Imagen','audio'=>'Audio','video'=>'Video','texto'=>'Texto','enlace'=>'Enlace','presencial'=>'Presencial'] as $valor=>$etiqueta)<label class="campus-check"><input type="checkbox" name="modalidades[]" value="{{ $valor }}" @checked($tarea->modalidades->contains('modalidad', $valor))> {{ $etiqueta }}</label>@endforeach</div></fieldset>
                                </div>
                                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Guardar</button></div>
                            </form>
                        </div></div></div>
                    @endif
                </article>
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-clipboard-check"></i></span><h2>No hay asignaciones disponibles</h2><p>Las tareas publicadas aparecerán aquí.</p></div>
            @endforelse
        </div>
    </section>

    @if ($puedeGestionar)
        <div class="modal fade" id="crearTarea" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content campus-section-modal">
            <form id="crearTareaForm" method="POST" action="{{ route('campus.aulas.tareas.store', [$aula, $secciones->first()?->id]) }}">@csrf
                <div class="modal-header"><h2 class="modal-title">Nueva tarea</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body campus-form-grid">
                    <label class="campus-form-span">Sección<select id="crearTareaSeccion">@foreach($secciones as $seccion)<option value="{{ route('campus.aulas.tareas.store', [$aula, $seccion]) }}">{{ $seccion->titulo }}</option>@endforeach</select></label>
                    <label class="campus-form-span">Título<input name="titulo" maxlength="200" required></label>
                    <label class="campus-form-span">Instrucciones<textarea name="descripcion" rows="5" required></textarea></label>
                    <label>Puntos máximos<input type="number" name="puntos_maximos" min="0.01" step="0.01" placeholder="Opcional"></label>
                    <label>Bloque<select name="aula_bloque_calificacion_id"><option value="">Sin bloque</option>@foreach($bloques as $bloque)<option value="{{ $bloque->id }}">{{ $bloque->titulo }}</option>@endforeach</select></label>
                    <label>Disponible desde<input type="datetime-local" name="disponible_desde"></label>
                    <label>Fecha límite<input type="datetime-local" name="fecha_limite"></label>
                    <label>Cierre de entregas<input type="datetime-local" name="cierre_entregas"></label>
                    <label>Intentos máximos<input type="number" name="intentos_maximos" min="1" value="1"></label>
                    <label>Método de intentos<select name="metodo_calificacion_intentos"><option value="mejor">Mejor intento</option><option value="primero">Primer intento</option><option value="ultimo">Último intento</option><option value="promedio">Promedio</option></select></label>
                    <div><label class="campus-check"><input type="checkbox" name="permite_tardias" value="1"> Permitir tardías</label><label class="campus-check"><input type="checkbox" name="permite_reenvio" value="1"> Permitir reenvío</label></div>
                    <fieldset class="campus-form-span"><legend>Modalidades admitidas</legend><div class="campus-option-grid">@foreach(['documento'=>'Documento','imagen'=>'Imagen','audio'=>'Audio','video'=>'Video','texto'=>'Texto','enlace'=>'Enlace','presencial'=>'Presencial'] as $valor=>$etiqueta)<label class="campus-check"><input type="checkbox" name="modalidades[]" value="{{ $valor }}"> {{ $etiqueta }}</label>@endforeach</div></fieldset>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear borrador</button></div>
            </form>
        </div></div></div>
    @endif
@endsection

@push('scripts')
    <script>
        document.getElementById('crearTareaSeccion')?.addEventListener('change', function () {
            document.getElementById('crearTareaForm').action = this.value;
        });
    </script>
@endpush
