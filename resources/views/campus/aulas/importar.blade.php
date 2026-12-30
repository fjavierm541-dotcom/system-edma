@extends('layouts.campus')

@section('title', 'Importar contenido | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" pagina="contenidos" :puede-gestionar="true" />

    <section class="campus-sections" aria-labelledby="importar-title">
        <div class="campus-sections__heading flex-wrap gap-2">
            <div>
                <h2 id="importar-title">Importar contenido</h2>
                <p>Selecciona otra de tus aulas para reutilizar sus materiales y actividades.</p>
            </div>
            <a href="{{ route('campus.aulas.contenidos', $aula) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a Contenidos</a>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('campus.aulas.contenidos.importar', $aula) }}" class="row g-2 align-items-end mb-3">
                    <div class="col-md-9">
                        <label for="buscar-aula" class="form-label">Buscar aula de origen</label>
                        <input id="buscar-aula" class="form-control" name="buscar" value="{{ $buscar }}" placeholder="Grupo, programa, nivel o período">
                    </div>
                    <div class="col-md-3"><button class="btn btn-outline-primary w-100"><i class="bi bi-search" aria-hidden="true"></i> Buscar</button></div>
                </form>
                @if ($origenes->isEmpty())
                    <p class="text-muted mb-0">No se encontraron otras aulas autorizadas.</p>
                @else
                    <form method="GET" action="{{ route('campus.aulas.contenidos.importar', $aula) }}" class="row g-2 align-items-end">
                        <input type="hidden" name="buscar" value="{{ $buscar }}">
                        <div class="col-md-9">
                            <label for="origen-aula" class="form-label">Aula de origen</label>
                            <select id="origen-aula" name="origen" class="form-select" required>
                                <option value="">Selecciona un aula</option>
                                @foreach ($origenes as $opcion)
                                    <option value="{{ $opcion->id }}" @selected($origen?->id === $opcion->id)>{{ $opcion->grupoHistorico?->nombre }} · {{ $opcion->grupoHistorico?->nivelHistorico?->nombre }} · {{ $opcion->grupoHistorico?->periodoAcademicoHistorico?->nombre }} · {{ ['preparacion' => 'Preparación', 'activa' => 'Activa', 'cerrada' => 'Cerrada', 'archivada' => 'Archivada'][$opcion->estado] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3"><button class="btn btn-primary w-100">Previsualizar</button></div>
                    </form>
                @endif
            </div>
        </div>

        @if ($origen)
            <form id="seleccionImportacion" data-resumen="{{ route('campus.aulas.contenidos.importar.resumen', $aula) }}" method="POST" action="{{ route('campus.aulas.contenidos.importar.store', $aula) }}">
                @csrf
                <input type="hidden" name="origen" value="{{ $origen->id }}">
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="alert alert-info"><i class="bi bi-info-circle" aria-hidden="true"></i> Los contenidos se crearán como borradores. Se incluirán las secciones y los bloques necesarios. Las fechas se ajustarán según el inicio del nuevo grupo y podrás revisarlas antes de publicar.</div>
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <h3 class="h5">Seleccionar categorías</h3>
                        <label class="form-check fw-semibold mb-3"><input class="form-check-input" type="checkbox" name="todo" value="1" @checked(old('todo'))> Importar todo el contenido, secciones y bloques</label>
                        <div class="d-flex flex-wrap gap-3">
                            @foreach ($tipos as $tipo => $etiqueta)
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="tipos[]" value="{{ $tipo }}" @checked(in_array($tipo, old('tipos', [])))> {{ $etiqueta }}</label>
                            @endforeach
                        </div>
                    </div>
                </div>
                @forelse ($origen->secciones as $seccion)
                    <article class="campus-section-card mb-3">
                        <div class="card-body p-3">
                            <h3 class="h5">{{ $seccion->titulo }}</h3>
                            @if ($seccion->descripcion)<p class="text-muted">{{ Str::limit(strip_tags($seccion->descripcion), 200) }}</p>@endif
                            <label class="form-check fw-semibold mb-2"><input class="form-check-input" type="checkbox" name="secciones[]" value="{{ $seccion->id }}" @checked(in_array($seccion->id, old('secciones', [])))> Toda la sección</label>
                            @forelse ($seccion->contenidos as $contenido)
                                <label class="form-check py-2 border-top">
                                    <input class="form-check-input" type="checkbox" name="contenidos[]" value="{{ $contenido->id }}" @checked(in_array($contenido->id, old('contenidos', [])))>
                                    <span class="fw-medium">{{ $contenido->titulo }}</span>
                                    <span class="badge text-bg-light">{{ $tipos[$contenido->tipo] ?? $contenido->tipo }}</span>
                                    @if ($contenido->actividad?->bloqueCalificacion)<small class="d-block text-muted">Incluye el bloque {{ $contenido->actividad->bloqueCalificacion->titulo }}</small>@endif
                                    @if ($contenido->descripcion)<small class="d-block text-muted">{{ Str::limit(strip_tags($contenido->descripcion), 180) }}</small>@endif
                                </label>
                            @empty
                                <p class="text-muted small mb-0">Sección sin contenido.</p>
                            @endforelse
                        </div>
                    </article>
                @empty
                    <p class="text-muted">Esta aula no tiene secciones disponibles.</p>
                @endforelse
                @if ($origen->bloquesCalificacion->isNotEmpty())
                    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
                        <h3 class="h5">Bloques de calificación</h3>
                        <p class="text-muted small">Puedes importar bloques vacíos. Los necesarios para las actividades seleccionadas se incluirán automáticamente.</p>
                        @foreach ($origen->bloquesCalificacion as $bloque)
                            <label class="form-check"><input class="form-check-input" name="bloques[]" type="checkbox" value="{{ $bloque->id }}" @checked(in_array($bloque->id, old('bloques', [])))> {{ $bloque->titulo }}</label>
                        @endforeach
                    </div></div>
                @endif
                <div class="d-flex justify-content-end gap-2 flex-wrap">
                    <a href="{{ route('campus.aulas.contenidos', $aula) }}" class="btn btn-outline-secondary">Cancelar</a>
                    <button type="button" class="campus-sections__submit" data-bs-toggle="modal" data-bs-target="#confirmarImportacion">Confirmar importación</button>
                </div>
                <div class="modal fade" id="confirmarImportacion" tabindex="-1" aria-labelledby="confirmarImportacionTitulo" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content campus-section-modal">
                        <div class="modal-header"><h2 class="modal-title fs-5" id="confirmarImportacionTitulo">Importar selección</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                        <div class="modal-body text-break">
                            <input type="hidden" name="firma">
                            <div role="status" aria-live="polite" data-resumen-importacion></div>
                            <p class="small text-muted mt-2 mb-0">Las copias quedarán en borrador. Revisa las fechas antes de publicar.</p>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Revisar selección</button><button type="submit" disabled class="btn btn-primary">Importar</button></div>
                    </div></div>
                </div>
            </form>
        @endif
    </section>
@endsection

@if($origen)
    @push('scripts')
        @include('campus.aulas.partials.resumen-importacion')
    @endpush
@endif
