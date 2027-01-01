<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso restringido | Portal EDMA</title>
    @vite(['resources/js/app.js'])
</head>
<body class="bg-light">
    <main class="container py-5">
        <div class="card border-0 shadow-sm p-4 mx-auto" style="max-width: 32rem">
            <h1 class="h4">Acceso restringido</h1>
            <p>{{ $mensaje }}</p>
            <a href="{{ route('portal.inicio') }}" class="btn btn-primary">Volver al Portal</a>
            <form method="POST" action="{{ route('logout') }}" class="text-center mt-2">
                @csrf
                <button class="btn btn-link" type="submit">Cerrar sesión</button>
            </form>
        </div>
    </main>
</body>
</html>
