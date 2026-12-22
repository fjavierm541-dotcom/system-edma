@extends('layouts.campus')
@section('title', 'Constructor de evaluaciones | Campus EDMA')
@section('content')
    <x-campus.aula-encabezado :aula="$aula" pagina="asignaciones" :puede-gestionar="true" />
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @php
        $actividad = $evaluacion?->actividad;
        $contenido = $actividad?->contenido;
    @endphp
    <form @if($soloConfiguracion) method="POST" action="{{ route('campus.aulas.evaluaciones.update', [$aula, $contenido->aula_seccion_id, $evaluacion]) }}" @else data-evaluation-builder data-revision="{{ $revision }}" data-method="{{ $evaluacion ? 'PUT' : 'POST' }}" @endif>
        @csrf
        @if($soloConfiguracion)
            @method('PUT')
            <input type="hidden" name="puntos_maximos" value="{{ $actividad->puntos_maximos }}">
        @endif
        <section class="campus-module-panel">
            <div class="campus-sections__heading">
                <div><span class="campus-welcome__eyebrow">Borrador</span><h2>{{ $evaluacion ? 'Editar evaluación' : 'Nueva evaluación' }}</h2></div>
                <a class="btn btn-light" href="{{ route('campus.aulas.evaluaciones', $aula) }}">Volver</a>
            </div>
            <div class="campus-form-grid">
                <label class="campus-form-span">Sección
                    <select class="form-select" data-builder-section required @disabled($soloConfiguracion)>
                        @foreach($secciones as $seccion)
                            <option value="{{ $evaluacion ? route('campus.aulas.evaluaciones.update', [$aula, $seccion, $evaluacion]) : route('campus.aulas.evaluaciones.store', [$aula, $seccion]) }}" @selected($contenido?->aula_seccion_id === $seccion->id)>{{ $seccion->titulo }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="campus-form-span">Título<input class="form-control" name="titulo" required maxlength="200" value="{{ $contenido?->titulo }}"></label>
                <label class="campus-form-span">Instrucciones<textarea class="form-control" name="descripcion" rows="3">{{ $contenido?->descripcion }}</textarea></label>
                <label>Tipo<select class="form-select" name="categoria">
                    @foreach(['examen'=>'Examen','quiz'=>'Quiz','prueba'=>'Prueba','recuperacion'=>'Recuperación','reposicion'=>'Reposición'] as $valor=>$etiqueta)
                        <option value="{{ $valor }}" @selected($actividad?->categoria === $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select></label>
                <label>Bloque<select class="form-select" name="aula_bloque_calificacion_id"><option value="">Sin bloque</option>
                    @foreach($bloques as $bloque)<option value="{{ $bloque->id }}" @selected($actividad?->aula_bloque_calificacion_id === $bloque->id)>{{ $bloque->titulo }}</option>@endforeach
                </select></label>
            </div>
            <details class="mt-4" open>
                <summary class="fw-semibold">Disponibilidad y configuración</summary>
                <div class="campus-form-grid mt-3">
                    <label>Disponible desde<input class="form-control" type="datetime-local" name="disponible_desde" value="{{ $evaluacion?->disponible_desde?->format('Y-m-d\TH:i') }}"></label>
                    <label>Cierre<input class="form-control" type="datetime-local" name="cierre_at" value="{{ $evaluacion?->cierre_at?->format('Y-m-d\TH:i') }}"></label>
                    <label>Duración (minutos)<input class="form-control" type="number" name="duracion_minutos" min="1" max="1440" value="{{ $evaluacion?->duracion_minutos }}"></label>
                    <label>Intentos<input class="form-control" type="number" name="intentos_maximos" min="1" max="20" required value="{{ $evaluacion?->intentos_maximos ?? 1 }}"></label>
                    @foreach(['metodo_calificacion_intentos'=>['Método',['mejor'=>'Mejor','primero'=>'Primero','ultimo'=>'Último','promedio'=>'Promedio']], 'navegacion'=>['Navegación',['libre'=>'Libre','secuencial'=>'Secuencial']], 'modo_resultados'=>['Resultados',['despues_cierre'=>'Después del cierre','inmediato'=>'Inmediatos','manual'=>'Liberación manual']]] as $campo=>[$etiqueta,$opciones])
                        <label>{{ $etiqueta }}<select class="form-select" name="{{ $campo }}">
                            @foreach($opciones as $valor=>$nombre)<option value="{{ $valor }}" @selected($evaluacion?->{$campo} === $valor)>{{ $nombre }}</option>@endforeach
                        </select></label>
                    @endforeach
                    <div><label class="campus-check"><input type="checkbox" name="barajar_preguntas" value="1" @checked($evaluacion?->barajar_preguntas)> Barajar preguntas</label><label class="campus-check"><input type="checkbox" name="barajar_opciones" value="1" @checked($evaluacion?->barajar_opciones)> Barajar opciones</label></div>
                </div>
            </details>
        </section>
        <section class="campus-module-panel mt-3">
            @if($soloConfiguracion)
                <h2>Preguntas</h2>
                <div class="alert alert-info">Esta evaluación incluye recursos vinculados especiales. Puedes revisar las preguntas y modificar la configuración sin alterar esos recursos.</div>
                @foreach($evaluacion->preguntas->sortBy('orden') as $pregunta)
                    <div class="border-bottom py-2">
                        <p class="mb-1 fw-semibold">{{ $pregunta->preguntaVersion->enunciado }}</p>
                        <small class="text-muted">{{ number_format((float) $pregunta->puntos_maximos, 2) }} puntos</small>
                        @include('campus.aulas.evaluaciones.apoyo', ['pregunta' => $pregunta])
                        @foreach($pregunta->preguntaVersion->opciones->sortBy('orden') as $opcion)
                            <p class="mb-1">{{ $opcion->texto }} @if($opcion->es_correcta)<i class="bi bi-check-circle text-success" aria-label="Correcta"></i>@endif
                                @if($opcion->archivo_id)<a href="{{ route('campus.aulas.evaluaciones.apoyo', [$aula, $evaluacion, $pregunta, 'opcion', $opcion->id]) }}" target="_blank" rel="noopener">{{ $opcion->archivo?->nombre_original }}</a>@endif
                            </p>
                        @endforeach
                    </div>
                @endforeach
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="campus-sections__submit">Guardar configuración</button>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#publicarConstructor">Publicar y congelar</button>
                </div>
            @else
            <div class="campus-sections__heading">
                <div><h2>Preguntas</h2><p aria-live="polite"><span data-builder-count>0</span> preguntas · <strong data-builder-total>0.00</strong> puntos</p></div>
                <button type="button" class="campus-sections__create" data-builder-add><i class="bi bi-plus-lg"></i> Agregar pregunta</button>
            </div>
            <div data-builder-cards class="d-grid gap-3"></div>
            <div class="alert alert-danger mt-3" data-builder-errors role="alert" hidden></div>
            <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
                <button type="submit" class="campus-sections__submit">Guardar borrador</button>
                @if($evaluacion)
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#publicarConstructor" data-builder-publish>Publicar y congelar</button>
                @endif
                <span class="text-muted small" data-builder-status role="status"></span>
            </div>
            @endif
        </section>
    </form>
    @if($panelExcepciones)
        @include('campus.aulas.excepciones.panel')
    @endif
    @if($evaluacion)
        <div class="modal fade" id="publicarConstructor" tabindex="-1" aria-labelledby="publicarConstructorTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
                <div class="modal-header"><h2 class="modal-title" id="publicarConstructorTitulo">Publicar evaluación</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">Comprueba las preguntas y sus puntuaciones. Al publicar quedará congelada la definición de la evaluación.</div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><form method="POST" action="{{ route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]) }}">@csrf @method('PATCH')<input type="hidden" name="estado" value="publicado"><input type="hidden" name="revision" value="{{ $revision }}"><button class="btn btn-primary">Publicar</button></form></div>
            </div></div>
        </div>
    @endif
    <template data-builder-template>
        <article class="campus-resource-card border rounded-3 p-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <strong class="text-primary" data-question-number></strong>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary" data-action="up" aria-label="Subir pregunta"><i class="bi bi-arrow-up"></i></button>
                    <button type="button" class="btn btn-outline-secondary" data-action="down" aria-label="Bajar pregunta"><i class="bi bi-arrow-down"></i></button>
                    <button type="button" class="btn btn-outline-secondary" data-action="duplicate" aria-label="Duplicar pregunta"><i class="bi bi-copy"></i></button>
                    <button type="button" class="btn btn-outline-danger" data-action="remove" aria-label="Eliminar pregunta"><i class="bi bi-trash"></i></button>
                </div>
            </div>
            <div class="campus-form-grid">
                <label class="campus-form-span">Enunciado<textarea class="form-control" data-field="enunciado" rows="2" required maxlength="60000"></textarea></label>
                <label>Tipo<select class="form-select" data-field="tipo"><option value="seleccion_unica">Selección única</option><option value="seleccion_multiple">Selección múltiple</option><option value="verdadero_falso">Verdadero o falso</option><option value="respuesta_corta">Respuesta corta</option><option value="respuesta_abierta">Respuesta larga</option><option value="entrega_archivo">Carga de archivos</option></select></label>
                <label>Puntos<input class="form-control" type="number" data-field="puntos_maximos" min="0.01" max="99999999.99" step="0.01" required></label>
                <label data-mode>Calificación<select class="form-select" data-field="modo_calificacion"><option value="automatica">Automática</option><option value="manual">Manual</option></select></label>
                <div class="campus-form-span" data-options><p class="small text-muted">Marca las respuestas correctas.</p><div data-option-list></div><button type="button" class="btn btn-sm btn-outline-primary" data-action="option">Agregar opción</button></div>
                <div class="campus-form-span" data-short><label>Respuestas aceptadas (una por línea)<textarea class="form-control" data-field="respuestas_aceptadas" rows="3"></textarea></label><label class="campus-check"><input type="checkbox" data-field="distingue_mayusculas"> Distinguir mayúsculas</label></div>
                <p class="campus-form-span text-muted small" data-manual>El docente revisará la respuesta.</p>
                <details class="campus-form-span campus-question-media">
                    <summary class="fw-semibold"><i class="bi bi-paperclip" aria-hidden="true"></i> Agregar contenido multimedia <span data-media-count></span></summary>
                    <p class="small text-muted mt-2">Imágenes, audios, videos y documentos de apoyo.</p>
                    <input class="form-control form-control-sm" type="file" data-media-upload multiple aria-label="Agregar contenido multimedia" accept=".jpg,.jpeg,.png,.webp,.gif,.mp3,.wav,.m4a,.ogg,.mp4,.webm,.mov,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt">
                    <div class="d-grid gap-2 mt-2" data-media-list></div>
                </details>
                <div class="campus-form-span text-danger small" data-question-error role="alert"></div>
            </div>
        </article>
    </template>
    <script type="application/json" id="campus-builder-data">@json($preguntas, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
