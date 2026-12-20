<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Campus EDMA')</title>

    @vite(['resources/js/app.js'])
    @stack('styles')
</head>

<body class="campus-body">
    <a class="campus-skip-link" href="#campus-content">
        Saltar al contenido principal
    </a>

    <div class="campus-shell" id="campusShell">
        <x-campus.sidebar />

        <button
            type="button"
            class="campus-sidebar-overlay"
            id="campusSidebarOverlay"
            aria-label="Cerrar menú de navegación"
            aria-hidden="true"
            tabindex="-1"
        ></button>

        <div class="campus-main">
            <x-campus.navbar />

            <main class="campus-content" id="campus-content" tabindex="-1">
                <div class="campus-content-container">
                    <x-campus.alerts />
                    @yield('content')
                </div>
            </main>

            <x-campus.footer />
        </div>
    </div>

    @stack('scripts')
</body>
</html>
