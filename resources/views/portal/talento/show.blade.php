@extends('layouts.portal')
@section('title', 'Revisar perfil | Portal EDMA')
@section('page-title', 'Bolsa de talento')
@section('page-header')
<div class="portal-page-heading">
    <div>
        <span class="portal-page-eyebrow">Recursos Humanos · Bolsa de talento</span>
        <h1 class="text-break">{{ $perfil->nombres }} {{ $perfil->apellidos }}</h1>
        <p>Recibido el {{ $perfil->created_at?->format('d/m/Y H:i') }} · {{ $estados[$perfil->estado] }}</p>
    </div>
    <a class="btn btn-light" href="{{ route('portal.talento.index') }}"><i class="bi bi-arrow-left"></i> Volver al listado</a>
</div>
@endsection
@section('content')
<div class="row g-4">
    <div class="col-xl-6">
        <section class="portal-card">
            <div class="portal-card-header"><h2>Datos del postulante</h2></div>
            <div class="p-4 text-break">
                <dl>
                    <dt>Nacionalidad</dt><dd>{{ $perfil->paisNacionalidad->nombre }}</dd>
                    <dt>{{ $perfil->tipo_documento === 'dni' ? 'DNI' : 'Pasaporte' }}</dt><dd>{{ $perfil->numero_documento }}</dd>
                    <dt>Correo electrónico</dt><dd>{{ $perfil->correo_electronico }}</dd>
                    <dt>Teléfono</dt><dd>{{ $perfil->telefono }}</dd>
                    <dt>Área de interés</dt><dd>{{ $perfil->area_interes ?? 'Sin especificar' }}</dd>
                    <dt>Currículum vitae</dt><dd>{{ $perfil->cv_nombre_original }} · {{ ceil($perfil->cv_tamano_bytes / 1024) }} KiB</dd>
                </dl>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn portal-btn-primary" target="_blank" rel="noopener" href="{{ route('portal.talento.ver', $perfil) }}"><i class="bi bi-file-earmark-pdf"></i> Ver currículum</a>
                    <a class="btn btn-light" href="{{ route('portal.talento.descargar', $perfil) }}"><i class="bi bi-download"></i> Descargar PDF</a>
                </div>
            </div>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="portal-card">
            <div class="portal-card-header"><h2>Revisión administrativa</h2></div>
            <form class="p-4" id="revision-talento" method="post" action="{{ route('portal.talento.update', $perfil) }}">
                @csrf
                @method('PATCH')
                <p>{{ $perfil->revisada_at ? 'Última revisión por '.$perfil->revisadaPor->username.' el '.$perfil->revisada_at->format('d/m/Y H:i') : 'Pendiente de primera revisión' }}</p>
                <label class="form-label" for="estado">Estado</label>
                <select name="estado" id="estado" class="form-select mb-3" required>
                    @foreach($estados as $clave => $nombre)
                        <option value="{{ $clave }}" @selected(old('estado', $perfil->estado) === $clave)>{{ $nombre }}</option>
                    @endforeach
                </select>
                <label class="form-label" for="observaciones">Observaciones internas</label>
                @php($notas = old('observaciones_administracion', $perfil->observaciones_administracion))
                <textarea id="observaciones" class="form-control mb-3" name="observaciones_administracion" rows="5" maxlength="16000">{{ is_string($notas) ? $notas : '' }}</textarea>
                <button type="button" class="btn portal-btn-primary" data-bs-toggle="modal" data-bs-target="#confirmarRevision">Guardar revisión</button>
            </form>
        </section>
    </div>
</div>
<div class="modal fade" id="confirmarRevision" tabindex="-1" aria-labelledby="tituloRevision" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content portal-modal">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="tituloRevision">¿Guardar la revisión?</h2>
                <button class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">Se guardarán el estado y las observaciones. Su usuario y la fecha actual quedarán registrados como última revisión.</div>
            <div class="modal-footer">
                <button class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn portal-btn-primary" type="submit" form="revision-talento">Confirmar</button>
            </div>
        </div>
    </div>
</div>
@endsection
