<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Cambiar contraseña | EDMA Portal
    </title>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

</head>


<body class="bg-light">

<div
    class="container min-vh-100 d-flex align-items-center justify-content-center py-4"
>

    <div class="row w-100 justify-content-center">

        <div class="col-md-7 col-lg-5">

            <div class="card shadow border-0 rounded-4">

                <div class="card-body p-4 p-md-5">

                    {{-- =====================================================
                         Encabezado
                         ===================================================== --}}

                    <div class="mb-4">

                        <h1 class="h4 fw-bold mb-2">
                            Establezca una nueva contraseña
                        </h1>

                        <p class="text-muted mb-0">{{ $temporal ? 'Está utilizando una contraseña temporal. Establezca su contraseña personal antes de continuar.' : 'Ingrese su contraseña actual para confirmar el cambio.' }}</p>

                    </div>


                    {{-- =====================================================
                         Formulario
                         ===================================================== --}}

                    <form
                        method="POST"
                        action="{{ route('password.change.update') }}"
                    >

                        @csrf
                        @method('PUT')
                        @include('auth.campos-password')

                        <div class="d-grid">

                            <button
                                type="submit"
                                class="btn btn-primary"
                            >
                                Guardar nueva contraseña
                            </button>

                        </div>

                    </form>


                    {{-- =====================================================
                         Cerrar sesión
                         ===================================================== --}}

                    <form
                        method="POST"
                        action="{{ route('logout') }}"
                        class="mt-4 text-center"
                    >

                        @csrf

                        <button
                            type="submit"
                            class="btn btn-link text-muted"
                        >
                            Cerrar sesión
                        </button>

                    </form>

                </div>

            </div>

        </div>

    </div>

</div>

</body>

</html>
