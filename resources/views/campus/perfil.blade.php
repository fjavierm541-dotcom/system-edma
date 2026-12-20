@extends('layouts.campus')

@section('title', 'Mi perfil | Campus EDMA')

@section('content')
    @php
        $usuario = auth('campus')->user();
        $persona = $usuario->persona;
        $rolesCampus = $usuario->roles
            ->where('activo', true)
            ->pluck('nombre')
            ->intersect(['Docente', 'Estudiante'])
            ->implode(', ');
    @endphp

    <section class="campus-profile" aria-labelledby="campus-profile-title">
        <span class="campus-profile__avatar" aria-hidden="true">{{ $persona?->iniciales ?: 'ED' }}</span>
        <div>
            <span class="campus-welcome__eyebrow">Cuenta del Campus</span>
            <h1 id="campus-profile-title">{{ $persona?->nombre_completo ?: $usuario->username }}</h1>
            <dl>
                <div><dt>Código EDMA</dt><dd>{{ $usuario->username }}</dd></div>
                <div><dt>Acceso</dt><dd>{{ $rolesCampus }}</dd></div>
            </dl>
            <p>La información académica detallada del perfil se incorporará en una etapa posterior.</p>
        </div>
    </section>
@endsection
