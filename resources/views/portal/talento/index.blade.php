@extends('layouts.portal')
@section('title', 'Bolsa de talento | Portal EDMA')
@section('page-title', 'Bolsa de talento')
@section('page-header')
<div class="portal-page-heading">
    <div>
        <span class="portal-page-eyebrow">Recursos Humanos</span>
        <h1>Bolsa de talento</h1>
        <p>Consulte los perfiles recibidos desde el sitio web y revise sus currículums.</p>
    </div>
</div>
@endsection
@section('content')
<section class="portal-card">
    <div class="portal-card-header portal-card-header-responsive">
        <h2>Postulaciones</h2>
        <span class="portal-results-count">{{ $postulaciones->total() }} {{ $postulaciones->total() === 1 ? 'perfil' : 'perfiles' }}</span>
    </div>
    <div class="portal-filter-area">
        <form class="row g-3 align-items-end" action="{{ route('portal.talento.index') }}" method="get">
            <div class="col-md-6 col-xl-4">
                <label class="form-label" for="buscar">Nombre, correo o documento</label>
                <input class="form-control" id="buscar" type="search" name="buscar" maxlength="200" value="{{ $filtros['buscar'] ?? '' }}">
            </div>
            <div class="col-md-6 col-xl-4">
                <label class="form-label" for="pais">Nacionalidad</label>
                <select class="form-select" id="pais" name="pais">
                    <option value="">Todos los países</option>
                    @foreach($paises as $pais)
                        <option value="{{ $pais->id }}" @selected(($filtros['pais'] ?? '') == $pais->id)>{{ $pais->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 col-xl-4">
                <label class="form-label" for="estado">Estado</label>
                <select class="form-select" id="estado" name="estado">
                    <option value="">Todos los estados</option>
                    @foreach($estados as $clave => $nombre)
                        <option value="{{ $clave }}" @selected(($filtros['estado'] ?? '') === $clave)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 col-xl-4">
                <label class="form-label" for="area">Área de interés</label>
                <input class="form-control" id="area" name="area" maxlength="150" value="{{ $filtros['area'] ?? '' }}">
            </div>
            <div class="col-md-6 col-xl-4">
                <label class="form-label" for="fecha">Fecha de recepción</label>
                <input class="form-control" id="fecha" type="date" name="fecha" value="{{ $filtros['fecha'] ?? '' }}">
            </div>
            <div class="col-md-6 col-xl-4 d-flex gap-2">
                <button class="btn portal-btn-primary"><i class="bi bi-search"></i> Buscar</button>
                <a class="btn btn-light" href="{{ route('portal.talento.index') }}">Limpiar</a>
            </div>
        </form>
    </div>
    @if($postulaciones->count())
        <div class="portal-table-responsive">
            <table class="table portal-table align-middle mb-0">
                <thead><tr>
                    <th>Nombre completo</th><th>Nacionalidad</th><th>Área de interés</th>
                    <th>Recepción</th><th>Estado</th><th>Acciones</th>
                </tr></thead>
                <tbody>
                @foreach($postulaciones as $perfil)
                    <tr>
                        <td class="text-break"><a class="portal-table-primary" href="{{ route('portal.talento.show', $perfil) }}">{{ $perfil->nombres }} {{ $perfil->apellidos }}</a></td>
                        <td>{{ $perfil->paisNacionalidad->nombre }}</td>
                        <td class="text-break">{{ $perfil->area_interes ?? 'Sin especificar' }}</td>
                        <td>{{ $perfil->created_at?->format('d/m/Y H:i') }}</td>
                        <td><span class="badge rounded-pill text-bg-light">{{ $estados[$perfil->estado] }}</span></td>
                        <td>
                            <div class="dropdown">
                                <button class="portal-table-action" type="button" data-bs-toggle="dropdown"
                                        data-bs-config='{"popperConfig":{"strategy":"fixed"}}' aria-expanded="false"
                                        aria-label="Acciones de {{ $perfil->nombres }}"><i class="bi bi-three-dots-vertical"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end portal-actions-menu">
                                    <li><a class="dropdown-item" href="{{ route('portal.talento.show', $perfil) }}">Revisar perfil</a></li>
                                    <li><a class="dropdown-item" target="_blank" rel="noopener" href="{{ route('portal.talento.ver', $perfil) }}">Ver currículum</a></li>
                                    <li><a class="dropdown-item" href="{{ route('portal.talento.descargar', $perfil) }}">Descargar PDF</a></li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="p-5 text-center">
            <i class="bi bi-inbox fs-2"></i>
            <p>{{ array_filter($filtros) ? 'No se encontraron perfiles. Pruebe con otros filtros.' : 'Aún no se han recibido postulaciones.' }}</p>
        </div>
    @endif
    @if($postulaciones->hasPages())
        <div class="portal-table-footer">{{ $postulaciones->links() }}</div>
    @endif
</section>
@endsection
