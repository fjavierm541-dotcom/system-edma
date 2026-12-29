@extends('layouts.portal')

@section('title', 'Aulas virtuales | Portal EDMA')
@section('page-title', 'Aulas virtuales')

@section('page-header')
    <div class="portal-page-heading">
        <div>
            <span class="portal-page-eyebrow">Gestión académica</span>
            <h1>Aulas virtuales</h1>
            <p>Consulte las aulas del Campus EDMA y su estado académico.</p>
        </div>
        <div class="portal-page-actions">
            <form method="POST" action="{{ route('portal.aulas-virtuales.sincronizar') }}">
                @csrf
                <button class="btn portal-btn-primary" type="submit"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Sincronizar aulas</button>
            </form>
        </div>
    </div>
@endsection

@section('content')
    <h2 class="h6 mb-2">Resumen institucional</h2>
    <section aria-label="Resumen institucional" class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-2 mb-4">
        @foreach(['total' => 'Total de aulas', 'preparacion' => 'En preparación', 'activa' => 'Activas', 'cerrada' => 'Cerradas', 'archivada' => 'Archivadas'] as $clave => $etiqueta)
            <div class="col">
                <article class="portal-summary-card h-100 p-3">
                    <div class="portal-summary-icon d-none d-xxl-grid {{ $clave === 'activa' ? 'portal-summary-icon-success' : '' }}"><i class="bi {{ ['total'=>'bi-grid','preparacion'=>'bi-pencil-square','activa'=>'bi-check-circle','cerrada'=>'bi-lock','archivada'=>'bi-archive'][$clave] }}" aria-hidden="true"></i></div>
                    <div><span>{{ $etiqueta }}</span><strong>{{ number_format($resumen[$clave]) }}</strong></div>
                </article>
            </div>
        @endforeach
    </section>

    <section class="portal-card">
        <div class="portal-card-header portal-card-header-responsive">
            <div><h2>Aulas registradas</h2><p>Filtre por grupo, período o asignación docente.</p></div>
            <span class="portal-results-count">{{ $aulas->total() }} {{ $aulas->total() === 1 ? 'resultado' : 'resultados' }}</span>
        </div>
        <div class="portal-filter-area">
            <form method="GET" action="{{ route('portal.aulas-virtuales.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-lg-4">
                    <label class="form-label small fw-semibold" for="aulas-buscar">Buscar</label>
                    <div class="portal-search-field"><i class="bi bi-search" aria-hidden="true"></i><input id="aulas-buscar" type="search" class="form-control" name="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Código, grupo, programa o período"></div>
                </div>
                <div class="col-6 col-md-4 col-lg-4">
                    <label class="form-label small fw-semibold" for="aulas-periodo">Período académico</label>
                    <select name="periodo" id="aulas-periodo" class="form-select"><option value="">Todos</option>@foreach($periodos as $periodo)<option value="{{ $periodo->id }}" @selected(($filtros['periodo'] ?? null) == $periodo->id)>{{ $periodo->nombre }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-4 col-lg-4">
                    <label class="form-label small fw-semibold" for="aulas-programa">Programa</label>
                    <select name="programa" id="aulas-programa" class="form-select"><option value="">Todos</option>@foreach($programas as $programa)<option value="{{ $programa->id }}" @selected(($filtros['programa'] ?? null) == $programa->id)>{{ $programa->nombre }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <label class="form-label small fw-semibold" for="aulas-nivel">Nivel</label>
                    <select name="nivel" id="aulas-nivel" class="form-select"><option value="">Todos</option>@foreach($niveles as $nivel)<option value="{{ $nivel->id }}" @selected(($filtros['nivel'] ?? null) == $nivel->id)>{{ $nivel->programaHistorico?->nombre }} · {{ $nivel->nombre }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <label class="form-label small fw-semibold" for="aulas-docente">Docente (vigente o histórico)</label>
                    <select name="docente" id="aulas-docente" class="form-select"><option value="">Todos</option>@foreach($docentes as $docente)<option value="{{ $docente->id }}" @selected(($filtros['docente'] ?? null) == $docente->id)>{{ $docente->empleado?->persona?->nombre_completo ?: 'Docente histórico' }} · {{ $docente->codigo_docente }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <label class="form-label small fw-semibold" for="aulas-estado">Estado del aula</label>
                    <select name="estado" id="aulas-estado" class="form-select"><option value="">Todos</option>@foreach($estados as $estado => $etiqueta)<option value="{{ $estado }}" @selected(($filtros['estado'] ?? null) === $estado)>{{ $etiqueta }}</option>@endforeach</select>
                </div>
                <div class="col-12 col-lg-3 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn portal-btn-primary"><i class="bi bi-funnel" aria-hidden="true"></i> Aplicar</button>
                    <a href="{{ route('portal.aulas-virtuales.index') }}" class="btn btn-outline-secondary">Limpiar</a>
                </div>
            </form>
        </div>

        @if($aulas->isNotEmpty())
            <div class="portal-table-responsive">
                <table class="table portal-table align-middle mb-0">
                    <thead><tr><th>Programa y nivel</th><th>Grupo</th><th>Período</th><th>Docente</th><th>Estudiantes activos</th><th>Inicio y cierre</th><th>Estado</th><th class="text-end">Detalle</th></tr></thead>
                    <tbody>
                        @foreach($aulas as $aula)
                            @php
                                $grupo = $aula->grupoHistorico;
                                $asignaciones = $grupo?->docentes ?? collect();
                                $vigentes = $asignaciones->where('activo', true);
                            @endphp
                            <tr>
                                <td><strong>{{ $grupo?->nivelHistorico?->programaHistorico?->nombre ?? 'Programa histórico' }}</strong><small class="d-block text-muted">{{ $grupo?->nivelHistorico?->nombre ?? 'Nivel histórico' }}</small></td>
                                <td><strong>{{ $grupo?->nombre ?? 'Grupo histórico' }}</strong><small class="d-block text-muted">{{ $grupo?->codigo }}</small></td>
                                <td>{{ $grupo?->periodoAcademicoHistorico?->nombre ?? 'Período histórico' }}</td>
                                <td>
                                    @include('portal.aulas-virtuales.partials.docentes', ['asignaciones' => $vigentes->isNotEmpty() ? $vigentes : $asignaciones->take(1)])
                                    @if($asignaciones->count() > max($vigentes->count(), 1))<small class="text-muted">Más asignaciones en el detalle</small>@endif
                                </td>
                                <td>{{ $aula->estudiantes_activos }}</td>
                                <td><span class="text-nowrap">{{ $grupo?->fecha_inicio?->format('d/m/Y') ?? '—' }}</span><small class="d-block text-muted text-nowrap">{{ $aula->cerrada_at ? 'Cierre' : 'Fin previsto' }} {{ ($aula->cerrada_at ?? $grupo?->fecha_fin)?->format('d/m/Y') ?? '—' }}</small></td>
                                <td><span @class(['portal-status-badge', 'portal-status-active' => $aula->estado === 'activa', 'portal-status-inactive' => $aula->estado !== 'activa'])><span></span>{{ $estados[$aula->estado] ?? $aula->estado }}</span></td>
                                <td class="text-end"><a href="{{ route('portal.aulas-virtuales.show', $aula) }}" class="btn btn-sm btn-outline-primary" aria-label="Consultar aula de {{ $grupo?->nombre }}"><i class="bi bi-eye" aria-hidden="true"></i> Consultar</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="portal-table-footer"><div class="portal-pagination-summary">Mostrando {{ $aulas->firstItem() }} a {{ $aulas->lastItem() }} de {{ $aulas->total() }} registros</div>{{ $aulas->links() }}</div>
        @else
            <div class="portal-empty-state"><div class="portal-empty-icon"><i class="bi bi-mortarboard" aria-hidden="true"></i></div><h3>No hay aulas disponibles</h3><p>Revise los filtros o sincronice los grupos que cumplan las condiciones académicas.</p></div>
        @endif
    </section>

    <section class="portal-card mt-4" aria-labelledby="pendientes-aula">
        <div class="portal-card-header portal-card-header-responsive">
            <div><h2 id="pendientes-aula">Grupos con docente asignado sin aula</h2><p>La sincronización crea las aulas que reúnen las condiciones académicas y actualiza su ciclo de vida.</p></div>
            <span class="portal-results-count">{{ $pendientes->total() }} pendientes</span>
        </div>
        @if($pendientes->isNotEmpty())
            <div class="portal-table-responsive"><table class="table portal-table align-middle mb-0"><thead><tr><th>Grupo</th><th>Docente</th><th>Condición</th><th class="text-end">Gestión académica</th></tr></thead><tbody>
                @foreach($pendientes as $grupo)
                    <tr><td><strong>{{ $grupo->nombre }}</strong><small class="d-block text-muted">{{ $grupo->codigo }} · {{ $grupo->periodoAcademicoHistorico?->nombre }}</small></td><td>@include('portal.aulas-virtuales.partials.docentes', ['asignaciones' => $grupo->docentes->where('activo', true)])</td><td>@if($gruposElegibles->contains($grupo->id))<span class="badge text-bg-success">Habilitado para sincronizar</span>@else<span class="badge text-bg-warning">Revisar condiciones académicas</span>@endif</td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('portal.grupos.show', $grupo) }}">Ver grupo</a></td></tr>
                @endforeach
            </tbody></table></div>
            <div class="portal-table-footer"><span>{{ $pendientes->total() }} grupos</span>{{ $pendientes->links() }}</div>
        @else
            <div class="p-4 text-muted"><i class="bi bi-check-circle text-success me-1" aria-hidden="true"></i> No hay grupos con docente asignado pendientes de aula.</div>
        @endif
    </section>
@endsection
