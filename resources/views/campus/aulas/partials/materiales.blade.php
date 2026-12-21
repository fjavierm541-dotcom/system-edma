<div class="campus-materials">
    <div class="campus-materials__heading">
        <h3>Materiales</h3>
        @if ($puedeGestionarSecciones)
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#crearMaterial{{ $seccion->id }}">Agregar material</button>
        @endif
    </div>
    <div class="campus-resource-grid">
        @forelse ($contenidos as $contenido)
            @php $material = $contenido->material; @endphp
            <article class="campus-resource-card">
                <div class="campus-resource-card__title">
                    <i class="bi {{ in_array($material?->tipo_recurso, ['enlace', 'texto']) ? 'bi-link-45deg' : 'bi-file-earmark' }}" aria-hidden="true"></i>
                    <div><h4>{{ $contenido->titulo }}</h4>@if ($esDocente)<small>{{ $contenido->estado === 'publicado' ? 'Publicado' : 'Borrador' }}</small>@endif</div>
                </div>
                @if (filled($contenido->descripcion))<p>{{ $contenido->descripcion }}</p>@endif
                @if ($material?->tipo_recurso === 'enlace')
                    <a href="{{ $material->url_externa }}" target="_blank" rel="noopener noreferrer" class="campus-resource-link">Abrir enlace <i class="bi bi-box-arrow-up-right"></i></a>
                @elseif ($material?->tipo_recurso === 'texto')
                    <p>{{ $material->contenido_texto }}</p>
                @elseif ($material?->archivo)
                    <a href="{{ route('campus.aulas.materiales.descargar', [$aula, $contenido]) }}" class="campus-resource-link"><i class="bi bi-download"></i> Descargar {{ $material->archivo->nombre_original }}</a>
                @endif
                @if ($puedeGestionarSecciones)
                    <div class="campus-inline-actions">
                        <button class="btn btn-sm btn-light" type="button" data-bs-toggle="modal" data-bs-target="#editarMaterial{{ $contenido->id }}">Editar</button>
                        <form method="POST" action="{{ route('campus.aulas.materiales.estado', [$aula, $contenido]) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="estado" value="{{ $contenido->estado === 'publicado' ? 'borrador' : 'publicado' }}">
                            <button class="btn btn-sm btn-outline-primary" type="submit">{{ $contenido->estado === 'publicado' ? 'Ocultar' : 'Publicar' }}</button>
                        </form>
                    </div>
                    <div class="modal fade" id="editarMaterial{{ $contenido->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
                            <form method="POST" action="{{ route('campus.aulas.materiales.update', [$aula, $seccion, $contenido]) }}" enctype="multipart/form-data">
                                @csrf @method('PUT')
                                <div class="modal-header"><h2 class="modal-title">Editar material</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                <div class="modal-body">
                                    <label>Título</label><input name="titulo" value="{{ $contenido->titulo }}" maxlength="200" required>
                                    <label>Descripción</label><textarea name="descripcion" rows="3">{{ $contenido->descripcion }}</textarea>
                                    <label>Tipo</label><select name="tipo_recurso" required>@foreach(['documento'=>'Documento o presentación','imagen'=>'Imagen','audio'=>'Audio','video'=>'Video','enlace'=>'Enlace','texto'=>'Texto'] as $valor=>$etiqueta)<option value="{{ $valor }}" @selected($material?->tipo_recurso === $valor)>{{ $etiqueta }}</option>@endforeach</select>
                                    <label>Nuevo archivo opcional</label><input type="file" name="archivo">
                                    <label>Enlace</label><input type="url" name="url_externa" value="{{ $material?->url_externa }}">
                                    <label>Contenido de texto</label><textarea name="contenido_texto" rows="4">{{ $material?->contenido_texto }}</textarea>
                                </div>
                                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Guardar</button></div>
                            </form>
                        </div></div>
                    </div>
                @endif
            </article>
        @empty
            <p class="campus-section-card__empty">No hay materiales disponibles en esta sección.</p>
        @endforelse
    </div>
</div>

@if ($puedeGestionarSecciones)
    <div class="modal fade" id="crearMaterial{{ $seccion->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
            <form method="POST" action="{{ route('campus.aulas.materiales.store', [$aula, $seccion]) }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header"><h2 class="modal-title">Agregar material</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <label>Título</label><input name="titulo" maxlength="200" required>
                    <label>Descripción</label><textarea name="descripcion" rows="3"></textarea>
                    <label>Tipo</label>
                    <select name="tipo_recurso" required>
                        <option value="documento">Documento o presentación</option><option value="imagen">Imagen</option>
                        <option value="audio">Audio</option><option value="video">Video</option><option value="enlace">Enlace</option><option value="texto">Texto</option>
                    </select>
                    <label>Archivo</label><input type="file" name="archivo">
                    <label>Enlace</label><input type="url" name="url_externa" placeholder="https://">
                    <label>Contenido de texto</label><textarea name="contenido_texto" rows="4"></textarea>
                    <small>Completa únicamente la fuente correspondiente al tipo seleccionado.</small>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear borrador</button></div>
            </form>
        </div></div>
    </div>
@endif
