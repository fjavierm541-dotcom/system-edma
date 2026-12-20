<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Iniciar sesión | EDMA Campus</title>
    @vite(['resources/js/app.js'])
</head>

<body class="edma-auth-page campus-auth-page">
    <main class="edma-auth" id="edmaAuth">
        <div class="edma-auth__background" aria-hidden="true"></div>
        <div class="edma-auth__cursor-glow" aria-hidden="true"></div>
        <div class="edma-auth__sparkles" aria-hidden="true">
            <span class="edma-auth__sparkle edma-auth__sparkle--1"></span>
            <span class="edma-auth__sparkle edma-auth__sparkle--2"></span>
            <span class="edma-auth__sparkle edma-auth__sparkle--3"></span>
            <span class="edma-auth__sparkle edma-auth__sparkle--4"></span>
        </div>

        <div class="edma-auth__center">
            <section class="edma-auth-card campus-auth-card" aria-labelledby="campus-login-title">
                <div class="edma-auth-card__top-light" aria-hidden="true"></div>

                <div class="edma-auth-card__logo-wrap">
                    <div class="edma-auth-card__logo">
                        <img src="{{ asset('images/brand/logo-edma.png') }}" alt="Edumerican Academy Honduras">
                    </div>
                </div>

                <header class="edma-auth-card__header">
                    <span class="edma-auth-card__eyebrow">EDMA CAMPUS</span>
                    <h1 id="campus-login-title">Bienvenido</h1>
                    <p>Ingrese con su Código EDMA y contraseña para acceder al entorno de aprendizaje.</p>
                </header>

                @if (session('success'))
                    <div class="alert alert-success" role="status">{{ session('success') }}</div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
                @endif

                <form method="POST" action="{{ route('campus.login.store') }}" class="edma-auth-form">
                    @csrf

                    <div class="edma-auth-field">
                        <label for="campus-username" class="edma-auth-field__label">Código EDMA</label>
                        <div class="edma-auth-field__control edma-auth-code-control @error('username') edma-auth-field__control--error @enderror">
                            <span class="edma-auth-code-prefix">EDMA-</span>
                            <input
                                type="text"
                                name="username"
                                id="campus-username"
                                data-edma-code-input
                                value="{{ old('username') }}"
                                placeholder="Ingrese su código EDMA"
                                autocomplete="username"
                                maxlength="13"
                                spellcheck="false"
                                autocapitalize="characters"
                                required
                                autofocus
                            >
                        </div>
                        @error('username')
                            <div class="edma-auth-field__error" role="alert">
                                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>{{ $message }}
                            </div>
                        @enderror
                        <div class="edma-auth-field__help">Escriba su código sin “EDMA” ni guiones.</div>
                    </div>

                    <div class="edma-auth-field">
                        <label for="campus-password" class="edma-auth-field__label">Contraseña</label>
                        <div class="edma-auth-field__control @error('password') edma-auth-field__control--error @enderror">
                            <i class="bi bi-lock" aria-hidden="true"></i>
                            <input
                                type="password"
                                name="password"
                                id="campus-password"
                                placeholder="Ingrese su contraseña"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="edma-auth-password-toggle" id="campusPasswordToggle" aria-label="Mostrar contraseña">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="edma-auth-field__error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="edma-auth-submit">
                        Ingresar al Campus
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                </form>

                <div class="campus-auth-switch">
                    <span>¿Desea ingresar al área administrativa?</span>
                    <a href="{{ route('login') }}">Ir a EDMA Portal</a>
                </div>
            </section>
            <p class="edma-auth__copyright">&copy; {{ now()->year }} Edumerican Academy Honduras</p>
        </div>
    </main>

    <script>
        document.getElementById('campusPasswordToggle')?.addEventListener('click', function () {
            const input = document.getElementById('campus-password');
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            this.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
            this.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    </script>
</body>
</html>
