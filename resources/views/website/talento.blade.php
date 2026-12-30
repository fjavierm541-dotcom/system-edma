@extends('layouts.web')
@section('title', 'Comparte tu perfil | Edumerican Academy Honduras')
@section('content')
<section class="edma-talento">
    <div class="container">
        <div class="row g-4 g-xl-5 align-items-start">
            <header class="col-lg-4">
                <a href="{{ route('website.jobs') }}" class="talento-back"><i class="bi bi-arrow-left"></i> Empleos</a>
                <h1>Comparte tu perfil</h1>
                <p>Nos gustaría conocerte. Cuéntanos cómo contactarte y adjunta tu currículum para futuras oportunidades en Edumerican Academy Honduras.</p>
                <p><i class="bi bi-shield-lock"></i> Solo el equipo de Administración podrá consultar tu perfil.</p>
            </header>
            <div class="col-lg-8">
                <form class="talento-panel" method="POST" action="{{ route('website.talento.store') }}" enctype="multipart/form-data" id="perfil-talento">
                    @csrf
                    <h2>Datos personales</h2>
                    <p>Completa todos los campos salvo el que se indica como opcional.</p>
                    @if ($limiteAlcanzado ?? false)
                        <div class="alert alert-warning" role="alert" tabindex="-1" autofocus>
                            Has alcanzado el límite de envíos. Espera un minuto y vuelve a adjuntar tu currículum.
                        </div>
                    @elseif ($errors->any())
                        <div class="alert alert-danger" role="alert" tabindex="-1" autofocus>
                            Revisa los campos señalados y vuelve a adjuntar tu currículum.
                        </div>
                    @endif
                    <div class="row g-3">
                        @foreach ([
                            'nombres' => ['Nombres', 100, 'text', 'given-name'],
                            'apellidos' => ['Apellidos', 100, 'text', 'family-name'],
                            'pais_nacionalidad_id' => ['Nacionalidad'],
                            'tipo_documento' => ['Tipo de documento'],
                            'numero_documento' => ['Número de identificación', 50, 'text', 'off'],
                            'correo_electronico' => ['Correo electrónico', 150, 'email', 'email'],
                            'telefono' => ['Teléfono con código internacional', 30, 'tel', 'tel'],
                            'area_interes' => ['Área de interés profesional (opcional)', 150, 'text', 'off'],
                        ] as $key => $field)
                            <div class="col-md-6">
                                <label for="{{ $key }}" class="form-label">{{ $field[0] }}</label>
                                @if ($key === 'telefono')
                                    @include('website.telefono-talento')
                                @elseif (count($field) === 1)
                                    <select class="form-select @error($key) is-invalid @enderror" required name="{{ $key }}" id="{{ $key }}">
                                        <option value="">Selecciona una opción</option>
                                        @foreach ($key === 'tipo_documento' ? ['dni' => 'DNI', 'pasaporte' => 'Pasaporte'] : $paises->pluck('nombre', 'id') as $value => $label)
                                            <option value="{{ $value }}" @selected(old($key) == $value)
                                                    @if($key === 'pais_nacionalidad_id') data-iso="{{ strtoupper($paises[$loop->index]->codigo_iso2) }}" @endif>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input class="form-control @error($key) is-invalid @enderror" id="{{ $key }}" name="{{ $key }}"
                                           type="{{ $field[2] }}" autocomplete="{{ $field[3] }}" maxlength="{{ $field[1] }}"
                                           value="{{ is_string(old($key)) ? old($key) : '' }}" @required($key !== 'area_interes')
                                           @if($key === 'numero_documento') pattern="[\p{L}\p{N}][\p{L}\p{N}.\s\/\-]*" @endif
                                           @if(in_array($key, ['nombres', 'apellidos'])) pattern=".*\p{L}.*" @endif>
                                @endif
                                @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                    <hr class="my-4">
                    <h2><label for="cv">Currículum vitae</label></h2>
                    <p id="cv-help">Adjunta un único PDF de hasta 5 MiB.</p>
                    <input type="file" class="form-control @error('cv') is-invalid @enderror" name="cv" id="cv"
                           accept=".pdf,application/pdf" aria-describedby="cv-help cv-detalle" required>
                    @error('cv')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div id="cv-detalle" aria-live="polite" class="mt-2 text-break">
                        @if ($errors->any() || ($limiteAlcanzado ?? false))
                            <strong>Vuelve a seleccionar el PDF antes de enviar.</strong>
                        @endif
                    </div>
                    <button type="button" class="btn btn-link px-0" id="cv-reemplazar" hidden>Reemplazar archivo</button>
                    <div class="form-check my-4">
                        <input class="form-check-input @error('consentimiento_aceptado') is-invalid @enderror" type="checkbox"
                               id="acepto" name="consentimiento_aceptado" value="1" required @checked(old('consentimiento_aceptado') === '1')>
                        <label for="acepto" class="form-check-label">Autorizo a Edumerican Academy Honduras a almacenar y tratar mis datos personales y mi currículum para evaluar mi perfil y contactarme sobre futuras oportunidades laborales.</label>
                        @error('consentimiento_aceptado')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="talento-action">Enviar mi perfil <i class="bi bi-arrow-right"></i></button>
                    <span role="status" class="ms-2" id="envio-talento"></span>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
@vite('resources/js/website/talento.js')
@endpush
