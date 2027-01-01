<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Cambiar contraseña | EDMA Campus</title>
    @vite(['resources/js/app.js'])
</head>

<body class="campus-password-page">
    <main class="campus-password-shell">
        <section class="campus-password-card" aria-labelledby="password-title">
            <div class="campus-password-card__brand">
                <img src="{{ asset('images/brand/logo-edma.png') }}" alt="">
                <span><strong>EDMA</strong><small>Campus</small></span>
            </div>

            <span class="campus-password-card__eyebrow">Seguridad de la cuenta</span>
            <h1 id="password-title">Establezca una nueva contraseña</h1>
            <p>{{ $temporal ? 'Está utilizando una contraseña temporal. Establezca su contraseña personal antes de continuar.' : 'Ingrese su contraseña actual para confirmar el cambio.' }}</p>

            <form method="POST" action="{{ route('campus.password.update') }}">
                @csrf
                @method('PUT')
                @include('auth.campos-password')

                <button type="submit" class="campus-password-card__submit">Guardar y continuar</button>
            </form>

            <form method="POST" action="{{ route('campus.logout') }}" class="text-center mt-3">
                @csrf
                <button type="submit" class="btn btn-link text-muted">Cerrar sesión del Campus</button>
            </form>
        </section>
    </main>
</body>
</html>
