@extends('layouts.web')
@section('title', 'Perfil recibido | Edumerican Academy Honduras')
@section('content')
<section class="edma-talento">
    <div class="container">
        <div class="talento-panel text-center mx-auto">
            <i class="bi bi-check-circle-fill display-4 text-success"></i>
            <h1>¡Tu perfil ha sido recibido!</h1>
            <p>Gracias por tu interés en formar parte de Edumerican Academy Honduras. Tu perfil será considerado para futuras oportunidades profesionales acordes con tu experiencia.</p>
            <p>Compartir tu perfil no garantiza una contratación ni implica que exista una vacante disponible.</p>
            <a class="talento-action mt-2" href="{{ route('website.jobs') }}"><i class="bi bi-arrow-left"></i> Volver a Empleos</a>
        </div>
    </div>
</section>
@endsection
