@props(['aula', 'portada'])

@php
    $seleccion = old('seleccion', $portada['seleccion']);
    $opciones = app(\App\Services\Campus\Aulas\GestionarPortadaAulaService::class)->opciones();
    if (!in_array($seleccion, $opciones, true)) $seleccion = $portada['seleccion'];
    $portadas = \App\Services\Campus\Aulas\GestionarPortadaAulaService::PORTADAS;
    $colores = \App\Services\Campus\Aulas\GestionarPortadaAulaService::COLORES;
    $imagenActual = $portada['seleccion'] === 'personalizada' ? $portada['imagen'] : null;
@endphp

<div class="modal fade" id="personalizarAulaModal" tabindex="-1" aria-labelledby="personalizarAulaTitulo" aria-hidden="true" data-campus-cover-modal data-current-selection="{{ $portada['seleccion'] }}" @if($errors->portada->any()) data-open-on-error @endif>
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <form class="modal-content campus-cover-modal" method="POST" enctype="multipart/form-data" action="{{ route('campus.aulas.portada.update', $aula) }}">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <div><h2 class="modal-title fs-5" id="personalizarAulaTitulo">Personalizar aula</h2><p class="small text-muted mb-0">Elige la apariencia de tu aula virtual.</p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @if($errors->portada->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->portada->first() }}</div>
                @endif
                <div class="campus-cover-editor">
                    <div class="campus-cover-editor__preview">
                        <h3 class="h6 mb-2">Vista previa</h3>
                        <div class="campus-cover-preview" data-cover-preview @if($portada['color']) style="background-color: {{ $portada['color'] }}" @endif>
                            <img data-cover-preview-image @if($portada['imagen']) src="{{ $portada['imagen'] }}" @else hidden @endif alt="">
                            <span data-cover-preview-icon @if($portada['imagen'] || $portada['color']) hidden @endif><i class="bi bi-mortarboard" aria-hidden="true"></i></span>
                            <div class="campus-cover-preview__text"><small>{{ $aula->grupoHistorico?->nivelHistorico?->programaHistorico?->nombre }}</small><strong>{{ $aula->grupoHistorico?->nombre ?? 'Aula' }}</strong></div>
                        </div>
                        <p class="small text-muted mt-2 mb-0" data-cover-preview-label aria-live="polite">Apariencia seleccionada</p>
                        <p class="small text-muted mt-1 mb-0">Se aplicará a las tarjetas y al encabezado.</p>
                    </div>
                    <div class="campus-cover-editor__options">
                        <fieldset class="mb-3">
                            <legend class="h6">Apariencia predeterminada</legend>
                            <label class="campus-cover-default">
                                <input type="radio" name="seleccion" value="predeterminada" data-cover-choice data-image="{{ $portada['predeterminada'] }}" data-label="Predeterminada" @checked($seleccion === 'predeterminada')>
                                <span><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Restaurar apariencia automática</span>
                                @if($portada['seleccion'] === 'predeterminada')<small class="badge text-bg-light">Actual</small>@endif
                            </label>
                        </fieldset>
                        <fieldset class="mb-4">
                            <legend class="h6">Portadas institucionales</legend>
                            <div class="campus-cover-gallery">
                                @foreach($portadas as $clave => $opcion)
                                    <label class="campus-cover-option">
                                        <input class="btn-check" type="radio" name="seleccion" value="institucional:{{ $clave }}" data-cover-choice data-image="{{ asset($opcion['ruta']) }}" data-label="{{ $opcion['nombre'] }}" @checked($seleccion === 'institucional:'.$clave)>
                                        <span class="campus-cover-option__tile"><img src="{{ asset($opcion['ruta']) }}" alt="" loading="lazy"><span>{{ $opcion['nombre'] }}</span>@if($portada['seleccion'] === 'institucional:'.$clave)<small>Actual</small>@endif</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset class="mb-4">
                            <legend class="h6">Colores sólidos</legend>
                            <div class="campus-cover-colors">
                                @foreach($colores as $color => $nombre)
                                    <label class="campus-cover-color">
                                        <input class="btn-check" type="radio" name="seleccion" value="color:{{ $color }}" data-cover-choice data-color="{{ $color }}" data-label="{{ $nombre }}" @checked($seleccion === 'color:'.$color)>
                                        <span class="campus-cover-color__tile" title="{{ $nombre }}"><span class="campus-cover-color__swatch" style="background-color: {{ $color }}"><i class="bi bi-check-lg" aria-hidden="true"></i></span><small>{{ $nombre }}</small>@if($portada['seleccion'] === 'color:'.$color)<small class="campus-cover-current">Actual</small>@endif</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend class="h6">Imagen personalizada</legend>
                            <label class="campus-cover-default mb-2">
                                <input type="radio" name="seleccion" value="personalizada" data-cover-choice data-image="{{ $imagenActual }}" data-label="Imagen personalizada" @checked($seleccion === 'personalizada')>
                                <span><i class="bi bi-image" aria-hidden="true"></i> {{ $imagenActual ? 'Conservar imagen actual' : 'Utilizar mi imagen' }}</span>
                                @if($imagenActual)<small class="badge text-bg-light">Actual</small>@endif
                            </label>
                            <label for="campusPortadaImagen" class="form-label small">{{ $imagenActual ? 'Reemplazar imagen' : 'Seleccionar imagen' }}</label>
                            <input class="form-control" id="campusPortadaImagen" type="file" name="imagen" accept="image/jpeg,image/png,image/webp" data-cover-upload aria-describedby="campusPortadaAyuda">
                            <div class="d-md-none mt-2" data-cover-mobile hidden>
                                <span class="small fw-semibold">Vista previa del recorte</span>
                                <div class="campus-cover-preview mt-1">
                                    <img alt="Vista previa de la portada personalizada">
                                    <div class="campus-cover-preview__text">
                                        <strong>{{ $aula->grupoHistorico?->nombre ?? 'Aula' }}</strong>
                                    </div>
                                </div>
                            </div>
                            <p class="form-text mb-0" id="campusPortadaAyuda">JPEG, PNG o WebP · hasta 3 MB. Se recomienda una imagen horizontal.</p>
                            <p class="text-danger small mt-1 mb-0" data-cover-upload-error role="alert"></p>
                        </fieldset>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar cambios</button></div>
        </form>
    </div>
</div>
