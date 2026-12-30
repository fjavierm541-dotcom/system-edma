@extends('layouts.campus')

@section('title', 'Asignaciones | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />
    @if (session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger campus-classroom-alert"><strong>No fue posible completar la acción.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel">
        <div class="campus-sections__heading">
            <div><span class="campus-welcome__eyebrow">Trabajo académico</span><h2>Asignaciones</h2><p>Consulta tareas y evaluaciones de esta aula.</p></div>
            <div class="campus-inline-actions">
                @if($puedeGestionar)
                    <a class="btn btn-outline-primary" href="{{ route('campus.aulas.evaluaciones.crear', $aula) }}">Crear evaluación</a>
                @endif
                @if ($puedeGestionar)<button class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearTarea"><i class="bi bi-plus-lg"></i> Nueva tarea</button>@endif
            </div>
        </div>
        <form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-3">
            <label class="mw-100">Tipo<select name="tipo" class="form-select">
                <option value="">Todos</option>
                <option value="tarea" @selected(request('tipo')==='tarea')>Tareas</option>
                <option value="evaluacion" @selected(request('tipo')==='evaluacion')>Evaluaciones</option>
                <option value="examen" @selected(request('tipo')==='examen')>Examen</option>
                <option value="quiz" @selected(request('tipo')==='quiz')>Quiz</option>
            </select></label>
            <label class="mw-100">Estado<select name="estado" class="form-select">
                <option value="">Todos</option>
                @foreach($filtros as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(request('estado')===$clave)>{{ $nombre }}</option>
                @endforeach
            </select></label>
            <button class="btn btn-primary">Aplicar</button>
            <a class="btn btn-light" href="{{ route('campus.aulas.tareas', $aula) }}">Limpiar</a>
        </form>
        <div class="campus-resource-grid">
            @forelse ($asignaciones as $asignacion)
                @include('campus.asignaciones.tarjeta', ['tarea' => $asignacion['tarea'] ?? null, 'es_docente' => $esDocente])
            @empty
                <div class="campus-empty-state"><span><i class="bi bi-clipboard-check"></i></span><h2>No hay asignaciones disponibles</h2><p>Revisa los filtros o vuelve más tarde.</p></div>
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
