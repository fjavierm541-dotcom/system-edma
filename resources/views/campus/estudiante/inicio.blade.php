@extends('layouts.campus')

@section('title', 'Inicio estudiante | Campus EDMA')

@section('content')
    <section class="campus-welcome campus-student-welcome" aria-labelledby="campus-page-title">
        <div class="campus-welcome__content">
            <span class="campus-welcome__eyebrow">Campus Estudiante</span>
            <h1 id="campus-page-title">Hola, {{ $nombres }}</h1>
            <p>Continúa tu aprendizaje y accede a las aulas que forman parte de tu recorrido académico.</p>
        </div>
        <span class="campus-welcome__icon" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
    </section>

    <section class="campus-dashboard-classrooms" aria-labelledby="mis-aulas-title">
        <div class="campus-dashboard-section-heading campus-dashboard-section-heading--actions">
            <div>
                <span>Tu aprendizaje</span>
                <h2 id="mis-aulas-title">Mis aulas</h2>
            </div>
            <a href="{{ route('campus.aulas') }}" class="campus-dashboard-see-all">
                Ver todas <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        </div>

        @if ($aulas->isEmpty())
            <div class="campus-empty-state campus-empty-state--dashboard">
                <span aria-hidden="true"><i class="bi bi-journal-bookmark"></i></span>
                <h2>Aún no tienes aulas disponibles</h2>
                <p>Cuando tu matrícula y el aula de tu grupo estén habilitadas, encontrarás aquí tu espacio de aprendizaje.</p>
            </div>
        @else
            <div class="campus-aulas-grid campus-aulas-grid--dashboard">
                @foreach ($aulas as $aula)
                    <x-campus.aula-card :aula="$aula" />
                @endforeach
            </div>
        @endif
    </section>
@endsection
