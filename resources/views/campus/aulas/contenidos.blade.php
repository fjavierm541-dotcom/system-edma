@extends('layouts.campus')

@php
    $grupo = $aula->grupoHistorico;
    $idsSecciones = $secciones->pluck('id')->map(fn ($id) => (int) $id)->all();
@endphp

@section('title', 'Contenidos · ' . ($grupo?->nombre ?? 'Aula') . ' | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionarSecciones" />

    @if (session('success'))
        <div class="alert alert-success campus-classroom-alert" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger campus-classroom-alert" role="alert">
            <strong>No fue posible completar la acción.</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('campus.aulas.partials.anuncios')

    <section class="campus-sections" aria-labelledby="secciones-aula-title">
        <div class="campus-sections__heading">
            <div>
                <span class="campus-welcome__eyebrow">Organización del aula</span>
                <h2 id="secciones-aula-title">Contenidos</h2>
                <p>Explora la información disponible en cada sección.</p>
            </div>
            <div class="campus-inline-actions">
                <a class="btn btn-light" href="{{ route('campus.aulas.evaluaciones', $aula) }}"><i class="bi bi-ui-checks-grid"></i> Evaluaciones</a>
                @if ($puedeGestionarSecciones)
                    <a class="btn btn-outline-primary" href="{{ route('campus.aulas.contenidos.importar', $aula) }}"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i> Importar contenido</a>
                    <button type="button" class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearSeccionModal">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        Nueva sección
                    </button>
                @endif
            </div>
        </div>

        @forelse ($secciones as $indice => $seccion)
            @php
                $esInicial = $seccion->titulo === 'Información general';
                $posicion = array_search((int) $seccion->id, $idsSecciones, true);
                $ordenArriba = $idsSecciones;
                $ordenAbajo = $idsSecciones;
                if ($posicion !== false && $posicion > 1) {
                    [$ordenArriba[$posicion - 1], $ordenArriba[$posicion]] = [$ordenArriba[$posicion], $ordenArriba[$posicion - 1]];
                }
                if ($posicion !== false && $posicion > 0 && $posicion < count($idsSecciones) - 1) {
                    [$ordenAbajo[$posicion + 1], $ordenAbajo[$posicion]] = [$ordenAbajo[$posicion], $ordenAbajo[$posicion + 1]];
                }
            @endphp

            <article class="campus-section-card">
                <div class="campus-section-card__header">
                    <button
                        type="button"
                        class="campus-section-card__toggle"
                        data-bs-toggle="collapse"
                        data-bs-target="#contenido-seccion-{{ $seccion->id }}"
                        aria-expanded="{{ $indice === 0 ? 'true' : 'false' }}"
                        aria-controls="contenido-seccion-{{ $seccion->id }}"
                    >
                        <span class="campus-section-card__order">{{ $seccion->orden }}</span>
                        <span>
                            <strong>{{ $seccion->titulo }}</strong>
                            @if ($puedeGestionarSecciones || $seccion->estado === 'borrador')
                                <small class="campus-section-state campus-section-state--{{ $seccion->estado }}">
                                    {{ $seccion->estado === 'publicada' ? 'Publicada' : 'Oculta' }}
                                </small>
                            @endif
                        </span>
                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>

                    @if ($puedeGestionarSecciones)
                        <div class="dropdown">
                            <button class="campus-section-card__menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Acciones de {{ $seccion->titulo }}">
                                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end campus-section-actions">
                                <li>
                                    <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#editarSeccionModal{{ $seccion->id }}">
                                        <i class="bi bi-pencil" aria-hidden="true"></i> Editar
                                    </button>
                                </li>
                                @unless ($esInicial)
                                    <li>
                                        <form method="POST" action="{{ route('campus.aulas.secciones.estado', [$aula, $seccion]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="estado" value="{{ $seccion->estado === 'publicada' ? 'borrador' : 'publicada' }}">
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi {{ $seccion->estado === 'publicada' ? 'bi-eye-slash' : 'bi-eye' }}" aria-hidden="true"></i>
                                                {{ $seccion->estado === 'publicada' ? 'Ocultar' : 'Publicar' }}
                                            </button>
                                        </form>
                                    </li>
                                    @if ($posicion > 1)
                                        <li>
                                            <form method="POST" action="{{ route('campus.aulas.secciones.reordenar', $aula) }}">
                                                @csrf
                                                @method('PUT')
                                                @foreach ($ordenArriba as $idOrdenado)<input type="hidden" name="secciones[]" value="{{ $idOrdenado }}">@endforeach
                                                <button class="dropdown-item" type="submit"><i class="bi bi-arrow-up" aria-hidden="true"></i> Mover arriba</button>
                                            </form>
                                        </li>
                                    @endif
                                    @if ($posicion > 0 && $posicion < count($idsSecciones) - 1)
                                        <li>
                                            <form method="POST" action="{{ route('campus.aulas.secciones.reordenar', $aula) }}">
                                                @csrf
                                                @method('PUT')
                                                @foreach ($ordenAbajo as $idOrdenado)<input type="hidden" name="secciones[]" value="{{ $idOrdenado }}">@endforeach
                                                <button class="dropdown-item" type="submit"><i class="bi bi-arrow-down" aria-hidden="true"></i> Mover abajo</button>
                                            </form>
                                        </li>
                                    @endif
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button class="dropdown-item text-danger" type="button" data-bs-toggle="modal" data-bs-target="#eliminarSeccionModal{{ $seccion->id }}">
                                            <i class="bi bi-trash3" aria-hidden="true"></i> Eliminar
                                        </button>
                                    </li>
                                @endunless
                            </ul>
                        </div>
                    @endif
                </div>

                <div @class(['collapse', 'show' => $indice === 0]) id="contenido-seccion-{{ $seccion->id }}">
                    <div class="campus-section-card__body">
                        @if (filled($seccion->descripcion))
                            <p>{{ $seccion->descripcion }}</p>
                        @else
                            <p class="campus-section-card__empty">Esta sección todavía no tiene información disponible.</p>
                        @endif

                        @include('campus.aulas.partials.materiales', ['contenidos' => $seccion->contenidos])
                    </div>
                </div>
            </article>

            @if ($puedeGestionarSecciones)
                <div class="modal fade" id="editarSeccionModal{{ $seccion->id }}" tabindex="-1" aria-labelledby="editarSeccionTitulo{{ $seccion->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content campus-section-modal">
                            <form method="POST" action="{{ route('campus.aulas.secciones.update', [$aula, $seccion]) }}">
                                @csrf
                                @method('PUT')
                                <div class="modal-header">
                                    <h2 class="modal-title" id="editarSeccionTitulo{{ $seccion->id }}">Editar sección</h2>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <div class="modal-body">
                                    <label for="titulo-seccion-{{ $seccion->id }}">Título</label>
                                    <input id="titulo-seccion-{{ $seccion->id }}" name="titulo" value="{{ $seccion->titulo }}" maxlength="150" required @readonly($esInicial)>
                                    <label for="descripcion-seccion-{{ $seccion->id }}">Descripción</label>
                                    <textarea id="descripcion-seccion-{{ $seccion->id }}" name="descripcion" rows="4">{{ $seccion->descripcion }}</textarea>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="submit" class="campus-sections__submit">Guardar cambios</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                @unless ($esInicial)
                    <div class="modal fade" id="eliminarSeccionModal{{ $seccion->id }}" tabindex="-1" aria-labelledby="eliminarSeccionTitulo{{ $seccion->id }}" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content campus-section-modal campus-section-modal--danger">
                                <form method="POST" action="{{ route('campus.aulas.secciones.destroy', [$aula, $seccion]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <div class="modal-body">
                                        <span class="campus-section-modal__icon" aria-hidden="true"><i class="bi bi-trash3"></i></span>
                                        <h2 id="eliminarSeccionTitulo{{ $seccion->id }}">Eliminar “{{ $seccion->titulo }}”</h2>
                                        <p>Esta acción está disponible únicamente cuando la sección no contiene información académica.</p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Conservar sección</button>
                                        <button type="submit" class="btn btn-danger">Eliminar sección</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endunless
            @endif
        @empty
            <div class="campus-empty-state campus-empty-state--dashboard">
                <span aria-hidden="true"><i class="bi bi-layers"></i></span>
                <h2>No hay secciones disponibles</h2>
                <p>Las secciones publicadas aparecerán en este espacio.</p>
            </div>
        @endforelse
    </section>

    @if ($puedeGestionarSecciones)
        <div class="modal fade" id="crearSeccionModal" tabindex="-1" aria-labelledby="crearSeccionTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content campus-section-modal">
                    <form method="POST" action="{{ route('campus.aulas.secciones.store', $aula) }}">
                        @csrf
                        <div class="modal-header">
                            <h2 class="modal-title" id="crearSeccionTitulo">Nueva sección</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <label for="titulo-nueva-seccion">Título</label>
                            <input id="titulo-nueva-seccion" name="titulo" value="{{ old('titulo') }}" maxlength="150" required>
                            <label for="descripcion-nueva-seccion">Descripción</label>
                            <textarea id="descripcion-nueva-seccion" name="descripcion" rows="4">{{ old('descripcion') }}</textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="campus-sections__submit">Crear sección</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
