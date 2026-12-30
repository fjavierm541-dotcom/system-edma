@php $contenido = $tarea->actividad->contenido; @endphp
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
