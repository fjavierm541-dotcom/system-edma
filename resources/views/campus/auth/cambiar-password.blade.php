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
            <p>Está utilizando una contraseña temporal. Debe reemplazarla antes de continuar en el Campus.</p>

            <form method="POST" action="{{ route('campus.password.update') }}">
                @csrf
                @method('PUT')

                <label for="password" class="form-label fw-semibold">Nueva contraseña</label>
                <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required autofocus>
                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text mb-4">Mínimo 8 caracteres, con mayúscula, minúscula, número y carácter especial.</div>

                <label for="password_confirmation" class="form-label fw-semibold">Confirmar nueva contraseña</label>
                <input type="password" name="password_confirmation" id="password_confirmation" class="form-control mb-4" autocomplete="new-password" required>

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
