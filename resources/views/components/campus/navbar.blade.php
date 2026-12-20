@php
    $usuario = auth('campus')->user();
    $persona = $usuario?->persona;
    $nombre = $persona?->nombre_completo ?: ($usuario?->username ?? 'Usuario');
    $iniciales = $persona?->iniciales ?: 'ED';
    $esDocente = $usuario?->tieneRolActivo('Docente') ?? false;
    $rol = $esDocente ? 'Docente' : 'Estudiante';
@endphp

<header class="campus-navbar">
    <div class="campus-navbar__left">
        <button
            type="button"
            class="campus-icon-button"
            id="campusSidebarToggle"
            aria-label="Contraer o expandir menú"
            aria-controls="campusSidebar"
            aria-expanded="true"
        >
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <div class="campus-navbar__identity">
            <small>Entorno de aprendizaje</small>
            <strong>EDMA Campus</strong>
        </div>
    </div>

    <div class="campus-navbar__right">
        <span
            class="campus-icon-button campus-icon-button--muted"
            aria-label="Notificaciones: próximamente"
            title="Notificaciones: próximamente"
        >
            <i class="bi bi-bell" aria-hidden="true"></i>
        </span>

        <div class="dropdown">
            <button
                type="button"
                class="campus-user"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                aria-label="Abrir menú de usuario"
            >
                <span class="campus-user__avatar" aria-hidden="true">{{ $iniciales }}</span>
                <span class="campus-user__details">
                    <strong>{{ $nombre }}</strong>
                    <small>{{ $rol }}</small>
                </span>
                <i class="bi bi-chevron-down campus-user__chevron" aria-hidden="true"></i>
            </button>

            <ul class="dropdown-menu dropdown-menu-end campus-user-menu">
                <li class="campus-user-menu__header">
                    <strong>{{ $nombre }}</strong>
                    <small>{{ $rol }}</small>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item" href="{{ route('campus.perfil') }}">
                        <i class="bi bi-person" aria-hidden="true"></i>
                        Mi perfil
                    </a>
                </li>
                <li>
                    <a class="dropdown-item" href="{{ route('portal.inicio') }}">
                        <i class="bi bi-grid" aria-hidden="true"></i>
                        EDMA Portal
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('campus.logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                            Cerrar sesión
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
