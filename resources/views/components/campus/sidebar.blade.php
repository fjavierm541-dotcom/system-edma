@php
    $opciones = [
        ['ruta' => 'campus.inicio', 'etiqueta' => 'Inicio', 'icono' => 'bi-house-door'],
        ['ruta' => 'campus.aulas', 'etiqueta' => 'Mis aulas', 'icono' => 'bi-journal-bookmark'],
        ['ruta' => 'campus.asignaciones', 'etiqueta' => 'Asignaciones', 'icono' => 'bi-clipboard-check'],
        ['ruta' => 'campus.calendario', 'etiqueta' => 'Calendario', 'icono' => 'bi-calendar3'],
    ];
@endphp

<aside class="campus-sidebar" id="campusSidebar" aria-label="Navegación principal del Campus">
    <div class="campus-sidebar__header">
        <a class="campus-brand" href="{{ route('campus.inicio') }}" aria-label="Ir al inicio de Campus EDMA">
            <span class="campus-brand__mark" aria-hidden="true">
                <img src="{{ asset('images/brand/logo-edma.png') }}" alt="">
            </span>
            <span class="campus-brand__text">
                <strong>EDMA</strong>
                <small>Campus</small>
            </span>
        </a>
    </div>

    <nav class="campus-navigation">
        <span class="campus-navigation__label">Navegación</span>

        @foreach ($opciones as $opcion)
            <a
                class="campus-navigation__link {{ request()->routeIs($opcion['ruta']) ? 'active' : '' }}"
                href="{{ route($opcion['ruta']) }}"
                @if (request()->routeIs($opcion['ruta'])) aria-current="page" @endif
                title="{{ $opcion['etiqueta'] }}"
            >
                <i class="bi {{ $opcion['icono'] }}" aria-hidden="true"></i>
                <span>{{ $opcion['etiqueta'] }}</span>
            </a>
        @endforeach
    </nav>

    <div class="campus-sidebar__footer">
        <span class="campus-sidebar__environment">
            <i class="bi bi-mortarboard" aria-hidden="true"></i>
            <span>
                <strong>Entorno académico</strong>
                <small>Campus EDMA</small>
            </span>
        </span>
    </div>
</aside>
