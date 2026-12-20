<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $status }} | EDMA Campus</title>
    @vite(['resources/js/app.js'])
</head>
<body class="campus-error-page">
    <main class="campus-error-card">
        <span class="campus-error-card__code">Error {{ $status }}</span>
        <h1>{{ $status === 403 ? 'Acceso no autorizado' : 'Página no encontrada' }}</h1>
        <p>
            {{ $status === 403
                ? 'Tu cuenta no tiene autorización para acceder a este recurso del Campus.'
                : 'La página solicitada no existe o ya no está disponible en EDMA Campus.' }}
        </p>
        <a href="{{ auth('campus')->check() ? route('campus.inicio') : route('campus.login') }}">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            {{ auth('campus')->check() ? 'Volver al Campus' : 'Ir al acceso del Campus' }}
        </a>
    </main>
</body>
</html>
