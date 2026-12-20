@extends('layouts.campus')

@section('title', $contenido['titulo'] . ' | Campus EDMA')

@section('content')
    <section class="campus-welcome" aria-labelledby="campus-page-title">
        <div class="campus-welcome__content">
            <span class="campus-welcome__eyebrow">Campus EDMA</span>
            <h1 id="campus-page-title">{{ $contenido['titulo'] }}</h1>
            <p>{{ $contenido['descripcion'] }}</p>
        </div>

        <span class="campus-welcome__icon" aria-hidden="true">
            <i class="bi {{ $contenido['icono'] }}"></i>
        </span>
    </section>

    <section class="campus-provisional" aria-labelledby="campus-provisional-title">
        <span class="campus-provisional__icon" aria-hidden="true">
            <i class="bi bi-layout-text-window-reverse"></i>
        </span>
        <div>
            <h2 id="campus-provisional-title">Estructura inicial del Campus</h2>
            <p>
                Esta vista permite revisar la navegación, el diseño responsivo y la integración visual.
                El contenido académico de esta sección aún no está habilitado.
            </p>
        </div>
    </section>
@endsection
