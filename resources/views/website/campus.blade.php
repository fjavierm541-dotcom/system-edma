@extends('layouts.web')

@section('title', 'EDMA Campus | Edumerican Academy Honduras')

@section('content')
    <section class="edma-placeholder">
        <div class="edma-container">
            <h1>EDMA Campus</h1>
            <p>Accede al entorno de aprendizaje para consultar tus aulas, contenidos y actividades académicas.</p>
            <a href="{{ route('campus.login') }}" class="edma-button edma-button--access edma-button--campus">
                <i class="bi bi-mortarboard" aria-hidden="true"></i>
                <span>Acceder a Campus EDMA</span>
            </a>
        </div>
    </section>
@endsection
