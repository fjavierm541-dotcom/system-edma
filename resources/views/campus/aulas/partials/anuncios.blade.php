<section class="campus-module-panel" aria-labelledby="anuncios-aula-title">
    <div class="campus-sections__heading">
        <div>
            <span class="campus-welcome__eyebrow">Comunicación</span>
            <h2 id="anuncios-aula-title">Anuncios</h2>
        </div>
        @if ($puedeGestionarSecciones)
            <button type="button" class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearAnuncioModal">
                <i class="bi bi-megaphone" aria-hidden="true"></i> Nuevo anuncio
            </button>
        @endif
    </div>

    <div class="campus-resource-grid">
        @forelse ($anuncios as $anuncio)
            <article class="campus-resource-card" id="anuncio-{{ $anuncio->id }}" tabindex="-1" data-anuncio>
                <div class="campus-resource-card__title">
                    <i class="bi bi-megaphone" aria-hidden="true"></i>
                    <div>
                        <h3>{{ $anuncio->titulo }}</h3>
                        @if ($esDocente)<small>{{ $anuncio->estado === 'publicado' ? 'Publicado' : 'Borrador' }}</small>@endif
                    </div>
                    @if ($anuncio->fijado)<span class="campus-resource-card__pin">Fijado</span>@endif
                </div>
                <p>{{ $anuncio->contenido }}</p>
                @if ($puedeGestionarSecciones)
                    <div class="campus-inline-actions">
                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#editarAnuncio{{ $anuncio->id }}">Editar</button>
                        <form method="POST" action="{{ route('campus.aulas.anuncios.estado', [$aula, $anuncio]) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="estado" value="{{ $anuncio->estado === 'publicado' ? 'borrador' : 'publicado' }}">
                            <button class="btn btn-sm btn-outline-primary" type="submit">{{ $anuncio->estado === 'publicado' ? 'Ocultar' : 'Publicar' }}</button>
                        </form>
                    </div>
                    <div class="modal fade" id="editarAnuncio{{ $anuncio->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
                            <form method="POST" action="{{ route('campus.aulas.anuncios.update', [$aula, $anuncio]) }}">
                                @csrf @method('PUT')
                                <div class="modal-header"><h2 class="modal-title">Editar anuncio</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                                <div class="modal-body">
                                    <label>Título</label><input name="titulo" value="{{ $anuncio->titulo }}" maxlength="200" required>
                                    <label>Mensaje</label><textarea name="contenido" rows="5" required>{{ $anuncio->contenido }}</textarea>
                                    <label class="campus-check"><input type="checkbox" name="fijado" value="1" @checked($anuncio->fijado)> Fijar al inicio</label>
                                </div>
                                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Guardar</button></div>
                            </form>
                        </div></div>
                    </div>
                @endif
            </article>
        @empty
            <p class="campus-section-card__empty">No hay anuncios disponibles.</p>
        @endforelse
    </div>
</section>

@if ($puedeGestionarSecciones)
    <div class="modal fade" id="crearAnuncioModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
            <form method="POST" action="{{ route('campus.aulas.anuncios.store', $aula) }}">
                @csrf
                <div class="modal-header"><h2 class="modal-title">Nuevo anuncio</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <label>Título</label><input name="titulo" maxlength="200" required>
                    <label>Mensaje</label><textarea name="contenido" rows="5" required></textarea>
                    <label class="campus-check"><input type="checkbox" name="fijado" value="1"> Fijar al inicio</label>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear borrador</button></div>
            </form>
        </div></div>
    </div>
@endif

@if($anuncios->isNotEmpty())
    @push('styles')
        <style>
            [data-anuncio] { scroll-margin-top: 6rem; }
            [data-anuncio].anuncio-seleccionado { outline: 3px solid var(--campus-accent, #d4aa45); outline-offset: 2px; }
        </style>
    @endpush
    @push('scripts')
        <script>
            (() => {
                let temporizador;
                function abrirAnuncio() {
                    const id = location.hash.slice(1);
                    if (!/^anuncio-[0-9]+$/.test(id)) return;
                    const anuncio = document.getElementById(id);
                    if (!anuncio?.hasAttribute('data-anuncio')) return;

                    const destacar = () => {
                        clearTimeout(temporizador);
                        document.querySelector('[data-anuncio].anuncio-seleccionado')?.classList.remove('anuncio-seleccionado');
                        anuncio.focus({preventScroll: true});
                        anuncio.scrollIntoView({block: 'center', behavior: 'instant'});
                        anuncio.classList.add('anuncio-seleccionado');
                        temporizador = setTimeout(() => anuncio.classList.remove('anuncio-seleccionado'), 3000);
                    };
                    const contenedor = anuncio.closest('.collapse:not(.show)');
                    if (contenedor) {
                        contenedor.addEventListener('shown.bs.collapse', destacar, {once: true});
                        window.bootstrap.Collapse.getOrCreateInstance(contenedor, {toggle: false}).show();
                    } else {
                        destacar();
                    }
                }
                window.addEventListener('load', abrirAnuncio);
                window.addEventListener('hashchange', abrirAnuncio);
            })();
        </script>
    @endpush
@endif
