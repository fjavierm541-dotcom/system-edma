<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Controllers - Autenticación
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Auth\CambiarPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\VerificarAccesoPortal;
use App\Http\Controllers\Campus\InicioCampusController;
use App\Http\Controllers\Campus\AulaCampusController;
use App\Http\Controllers\Campus\AulaSeccionCampusController;
use App\Http\Controllers\Campus\CalificacionCampusController;
use App\Http\Controllers\Campus\RecursoCampusController;
use App\Http\Controllers\Campus\TareaCampusController;
use App\Http\Controllers\Campus\EvaluacionCampusController;
use App\Http\Controllers\Campus\AsistenciaCampusController;
use App\Http\Controllers\Campus\ForoCampusController;
use App\Http\Controllers\Campus\CalendarioCampusController;
use App\Http\Controllers\Campus\ReporteCampusController;
use App\Http\Controllers\Campus\AsignacionCampusController;
use App\Http\Controllers\Campus\Auth\CambiarPasswordCampusController;
use App\Http\Controllers\Campus\Auth\LoginCampusController;

/*
|--------------------------------------------------------------------------
| Controllers - Portal
|--------------------------------------------------------------------------
*/
use App\Http\Controllers\Portal\MiPerfilDocenteController;
use App\Http\Controllers\Portal\CalificacionesAdminController;
use App\Http\Controllers\Portal\CalificacionesDocenteController;
use App\Http\Controllers\Portal\MisGruposDocenteController;
use App\Http\Controllers\Portal\InicioDocenteController;
use App\Http\Controllers\Portal\HistorialAcademicoController;
use App\Http\Controllers\Portal\MiPerfilController;
use App\Http\Controllers\Portal\ComprobanteMatriculaController;
use App\Http\Controllers\Portal\CuentaBancariaController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DocenteController;
use App\Http\Controllers\Portal\EmpleadoController;
use App\Http\Controllers\Portal\EstadoCuentaController;
use App\Http\Controllers\Portal\EstudianteController;
use App\Http\Controllers\Portal\EstudianteResponsableController;
use App\Http\Controllers\Portal\FormacionAcademicaController;
use App\Http\Controllers\Portal\GrupoController;
use App\Http\Controllers\Portal\GrupoDocenteController;
use App\Http\Controllers\Portal\GrupoHorarioController;
use App\Http\Controllers\Portal\HorarioController;
use App\Http\Controllers\Portal\InicioEstudianteController;
use App\Http\Controllers\Portal\InicioPortalController;
use App\Http\Controllers\Portal\MiMatriculaController;
use App\Http\Controllers\Portal\NivelController;
use App\Http\Controllers\Portal\PagoAdminController;
use App\Http\Controllers\Portal\PagosEstudianteController;
use App\Http\Controllers\Portal\PeriodoAcademicoController;
use App\Http\Controllers\Portal\PersonaController;
use App\Http\Controllers\Portal\ProgramaController;
use App\Http\Controllers\Portal\SolicitudInscripcionController;
use App\Http\Controllers\Portal\UsuarioController;
use App\Http\Controllers\Portal\ArchivoPortalController;
use App\Http\Controllers\Portal\DocumentoPersonaController;

/*
|--------------------------------------------------------------------------
| Controllers - Sitio web
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\SolicitudInscripcionPublicaController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\Website\ContactoController;
use App\Http\Controllers\Website\PostulacionController;
use App\Http\Controllers\Portal\BolsaTalentoController;
use App\Http\Controllers\Website\ProgramaController as WebsiteProgramaController;


/*
|--------------------------------------------------------------------------
| Página web institucional
|--------------------------------------------------------------------------
*/

Route::get(
    '/',
    [WebsiteController::class, 'home']
)->name('website.home');

Route::get(
    '/nosotros',
    [WebsiteController::class, 'about']
)->name('website.about');

Route::get(
    '/cursos',
    [WebsiteProgramaController::class, 'index']
)->name('website.courses');

Route::get(
    '/inscripciones',
    [WebsiteController::class, 'admissions']
)->name('website.admissions');

Route::get(
    '/empleos',
    [WebsiteController::class, 'jobs']
)->name('website.jobs');

Route::prefix('empleos/postularme')->name('website.talento.')->group(function () {
    Route::get('/', [PostulacionController::class, 'create'])->name('create');
    Route::post('/', [PostulacionController::class, 'store'])->middleware('throttle:talento')->name('store');
    Route::get('confirmacion', [PostulacionController::class, 'confirmacion'])->name('confirmacion');
});

Route::get(
    '/contacto',
    [WebsiteController::class, 'contact']
)->name('website.contact');

Route::post(
    '/contacto',
    [ContactoController::class, 'store']
)->name('website.contact.store');


/*
|--------------------------------------------------------------------------
| Solicitud pública de inscripción
|--------------------------------------------------------------------------
|
| Estas rutas son públicas.
| El aspirante todavía no posee una cuenta en el sistema.
|
*/

Route::prefix('inscripciones')
    ->name('inscripciones.')
    ->group(function () {

        Route::get(
            '/solicitud',
            [
                SolicitudInscripcionPublicaController::class,
                'create',
            ]
        )->name('solicitud');

        Route::post(
            '/solicitud',
            [
                SolicitudInscripcionPublicaController::class,
                'store',
            ]
        )->name('solicitud.store');

        Route::get(
            '/solicitud/enviada/{codigo}',
            [
                SolicitudInscripcionPublicaController::class,
                'success',
            ]
        )->name('solicitud.exito');
    });


/*
|--------------------------------------------------------------------------
| Autenticación
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Inicio de sesión
|--------------------------------------------------------------------------
|
| Solo pueden acceder usuarios que NO tengan
| una sesión iniciada.
|
*/

Route::middleware('guest')
    ->group(function () {

        Route::get(
            '/login',
            [LoginController::class, 'create']
        )->name('login');

        Route::post(
            '/login',
            [LoginController::class, 'store']
        )->name('login.store');
    });


/*
|--------------------------------------------------------------------------
| Acciones para usuarios autenticados
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'credential.current:web', VerificarAccesoPortal::class])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Cambio obligatorio de contraseña
        |--------------------------------------------------------------------------
        |
        | Estas rutas no utilizan password.change.required
        | porque deben estar disponibles precisamente cuando
        | debe_cambiar_password = true.
        |
        */

        Route::get(
            '/cambiar-password',
            [CambiarPasswordController::class, 'edit']
        )->name('password.change.edit');

        Route::put(
            '/cambiar-password',
            [CambiarPasswordController::class, 'update']
        )->name('password.change.update');


        /*
        |--------------------------------------------------------------------------
        | Cerrar sesión
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/logout',
            [LoginController::class, 'destroy']
        )->name('logout');
    });


/*
|--------------------------------------------------------------------------
| EDMA PORTAL
|--------------------------------------------------------------------------
|
| Todas las rutas del Portal requieren:
|
| 1. Usuario autenticado.
| 2. Haber cambiado la contraseña temporal.
|
| Después, cada área aplica el middleware
| correspondiente según el rol.
|
*/

Route::middleware([
        'auth',
        'credential.current:web',
        VerificarAccesoPortal::class,
        'password.change.required',
    ])
    ->prefix('portal')
    ->name('portal.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | ENTRADA GENERAL AL PORTAL
        |--------------------------------------------------------------------------
        |
        | /portal es únicamente la puerta de entrada.
        |
        | InicioPortalController determina el rol del usuario
        | y lo dirige a su Inicio correspondiente:
        |
        | Administrador -> portal.admin.inicio
        | Estudiante    -> portal.estudiante.inicio
        | Docente       -> portal.docente.inicio (cuando se habilite)
        |
        */

        Route::get(
            '/',
            InicioPortalController::class
        )->name('inicio');

        Route::get('personas/{persona}/fotografia', [ArchivoPortalController::class, 'fotografia'])
            ->whereNumber('persona')->name('personas.fotografia');

        /*
        |--------------------------------------------------------------------------
        |--------------------------------------------------------------------------
        | RUTAS DEL ADMINISTRADOR
        |--------------------------------------------------------------------------
        |--------------------------------------------------------------------------
        |
        | TODAS las funcionalidades exclusivas de Administración
        | deben agregarse dentro de este bloque.
        |
        */

        Route::middleware('rol:Administrador')
            ->group(function () {

                Route::prefix('bolsa-de-talento')->name('talento.')->middleware('can:gestionar-talento')
                    ->controller(BolsaTalentoController::class)->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('{id}', 'show')->whereNumber('id')->name('show');
                        Route::patch('{id}', 'update')->whereNumber('id')->name('update');
                        Route::get('{id}/cv', 'ver')->whereNumber('id')->name('ver');
                        Route::get('{id}/cv/descargar', 'descargar')->whereNumber('id')->name('descargar');
                    });

                /*
                |--------------------------------------------------------------------------
                | INICIO DEL ADMINISTRADOR
                |--------------------------------------------------------------------------
                |
                | La vista actual que antes llamábamos "Dashboard"
                | pasa a mostrarse como "Inicio".
                |
                */

                Route::get(
                    'admin/inicio',
                    [
                        DashboardController::class,
                        'index',
                    ]
                )->name('admin.inicio');


                /*
                |--------------------------------------------------------------------------
                | Compatibilidad temporal con la antigua ruta /dashboard
                |--------------------------------------------------------------------------
                |
                | Cuando terminemos de actualizar sidebar/navbar/enlaces,
                | esta redirección podrá eliminarse.
                |
                */

                Route::get(
                    'dashboard',
                    function () {
                        return redirect()
                            ->route(
                                'portal.admin.inicio'
                            );
                    }
                )->name('dashboard');


                /*
                |--------------------------------------------------------------------------
                | Usuarios y acceso al sistema
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'usuarios',
                    [UsuarioController::class, 'index']
                )->name('usuarios.index');

                Route::get(
                    'usuarios/crear',
                    [UsuarioController::class, 'create']
                )->name('usuarios.create');

                Route::post(
                    'usuarios',
                    [UsuarioController::class, 'store']
                )->name('usuarios.store');

                Route::patch(
                    'usuarios/{usuario}/estado',
                    [
                        UsuarioController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'usuarios.cambiar-estado'
                );

                Route::patch(
                    'usuarios/{usuario}/restablecer-password',
                    [
                        UsuarioController::class,
                        'restablecerPassword',
                    ]
                )->name(
                    'usuarios.restablecer-password'
                );


                /*
                |--------------------------------------------------------------------------
                | Personas
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'personas/{persona}/estado',
                    [
                        PersonaController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'personas.cambiar-estado'
                );

                Route::resource(
                    'personas',
                    PersonaController::class
                )->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Estudiantes
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'estudiantes/{estudiante}/estado',
                    [
                        EstudianteController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'estudiantes.cambiar-estado'
                );

                Route::resource(
                    'estudiantes',
                    EstudianteController::class
                )->except('destroy');

                /*
                |--------------------------------------------------------------------------
                | Documentos de personas
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'personas/{persona}/documentos/{documento}/ver',
                    [
                        DocumentoPersonaController::class,
                        'ver',
                    ]
                )->name(
                    'personas.documentos.ver'
                );

                Route::get(
                    'personas/{persona}/documentos/{documento}/descargar',
                    [
                        DocumentoPersonaController::class,
                        'descargar',
                    ]
                )->name(
                    'personas.documentos.descargar'
                );

                Route::patch(
                    'personas/{persona}/documentos/{documento}/verificacion',
                    [
                        DocumentoPersonaController::class,
                        'cambiarVerificacion',
                    ]
                )->name(
                    'personas.documentos.cambiar-verificacion'
                );


                /*
                |--------------------------------------------------------------------------
                | Responsables de estudiantes
                |--------------------------------------------------------------------------
                */

                Route::post(
                    'estudiantes/{estudiante}/responsables',
                    [
                        EstudianteResponsableController::class,
                        'store',
                    ]
                )->name(
                    'estudiantes.responsables.store'
                );

                Route::put(
                    'estudiantes/{estudiante}/responsables/{responsable}',
                    [
                        EstudianteResponsableController::class,
                        'update',
                    ]
                )->name(
                    'estudiantes.responsables.update'
                );

                Route::patch(
                    'estudiantes/{estudiante}/responsables/{responsable}/estado',
                    [
                        EstudianteResponsableController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'estudiantes.responsables.cambiar-estado'
                );


                /*
                |--------------------------------------------------------------------------
                | Empleados
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'empleados/{empleado}/estado',
                    [
                        EmpleadoController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'empleados.cambiar-estado'
                );

                Route::resource(
                    'empleados',
                    EmpleadoController::class
                )->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Formación académica de empleados
                |--------------------------------------------------------------------------
                */

                Route::post(
                    'empleados/{empleado}/formaciones-academicas',
                    [
                        FormacionAcademicaController::class,
                        'store',
                    ]
                )->name(
                    'empleados.formaciones-academicas.store'
                );

                Route::put(
                    'empleados/{empleado}/formaciones-academicas/{formacion}',
                    [
                        FormacionAcademicaController::class,
                        'update',
                    ]
                )->name(
                    'empleados.formaciones-academicas.update'
                );

                Route::patch(
                    'empleados/{empleado}/formaciones-academicas/{formacion}/estado',
                    [
                        FormacionAcademicaController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'empleados.formaciones-academicas.cambiar-estado'
                );


                /*
                |--------------------------------------------------------------------------
                | Cuentas bancarias de empleados
                |--------------------------------------------------------------------------
                */

                Route::post(
                    'empleados/{empleado}/cuentas-bancarias',
                    [
                        CuentaBancariaController::class,
                        'store',
                    ]
                )->name(
                    'empleados.cuentas-bancarias.store'
                );

                Route::put(
                    'empleados/{empleado}/cuentas-bancarias/{cuenta}',
                    [
                        CuentaBancariaController::class,
                        'update',
                    ]
                )->name(
                    'empleados.cuentas-bancarias.update'
                );

                Route::patch(
                    'empleados/{empleado}/cuentas-bancarias/{cuenta}/estado',
                    [
                        CuentaBancariaController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'empleados.cuentas-bancarias.cambiar-estado'
                );


                /*
                |--------------------------------------------------------------------------
                | Docentes
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'docentes/{docente}/estado',
                    [
                        DocenteController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'docentes.cambiar-estado'
                );

                Route::resource(
                    'docentes',
                    DocenteController::class
                )->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Programas académicos
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'programas/{programa}/estado',
                    [
                        ProgramaController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'programas.cambiar-estado'
                );

                Route::resource(
                    'programas',
                    ProgramaController::class
                )->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Niveles académicos
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'niveles/{nivel}/estado',
                    [
                        NivelController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'niveles.cambiar-estado'
                );

                Route::resource(
                    'niveles',
                    NivelController::class
                )
                    ->parameters([
                        'niveles' => 'nivel',
                    ])
                    ->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Períodos académicos
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'periodos/{periodo}/estado',
                    [
                        PeriodoAcademicoController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'periodos.cambiar-estado'
                );

                Route::resource(
                    'periodos',
                    PeriodoAcademicoController::class
                )
                    ->parameters([
                        'periodos' => 'periodo',
                    ])
                    ->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Horarios
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'horarios/{horario}/estado',
                    [
                        HorarioController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'horarios.cambiar-estado'
                );

                Route::resource(
                    'horarios',
                    HorarioController::class
                )
                    ->parameters([
                        'horarios' => 'horario',
                    ])
                    ->except('destroy');


                /*
                |--------------------------------------------------------------------------
                | Grupos académicos
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'grupos/{grupo}/estado',
                    [
                        GrupoController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'grupos.cambiar-estado'
                );

                Route::resource(
                    'grupos',
                    GrupoController::class
                )
                    ->parameters([
                        'grupos' => 'grupo',
                    ])
                    ->except('destroy');

                Route::get('aulas-virtuales', [\App\Http\Controllers\Portal\AulaVirtualAdminController::class, 'index'])->name('aulas-virtuales.index');
                Route::post('aulas-virtuales/sincronizar', [\App\Http\Controllers\Portal\AulaVirtualAdminController::class, 'sincronizar'])->name('aulas-virtuales.sincronizar');
                Route::get('aulas-virtuales/{aulaVirtual}', [\App\Http\Controllers\Portal\AulaVirtualAdminController::class, 'show'])->name('aulas-virtuales.show');


                /*
                |--------------------------------------------------------------------------
                | Horarios de grupos
                |--------------------------------------------------------------------------
                */

                Route::post(
                    'grupos/{grupo}/horarios',
                    [
                        GrupoHorarioController::class,
                        'store',
                    ]
                )->name(
                    'grupos.horarios.store'
                );

                Route::put(
                    'grupos/{grupo}/horarios/{grupoHorario}',
                    [
                        GrupoHorarioController::class,
                        'update',
                    ]
                )->name(
                    'grupos.horarios.update'
                );

                Route::delete(
                    'grupos/{grupo}/horarios/{grupoHorario}',
                    [
                        GrupoHorarioController::class,
                        'destroy',
                    ]
                )->name(
                    'grupos.horarios.destroy'
                );


                /*
                |--------------------------------------------------------------------------
                | Docentes asignados a grupos
                |--------------------------------------------------------------------------
                */

                Route::post(
                    'grupos/{grupo}/docentes',
                    [
                        GrupoDocenteController::class,
                        'store',
                    ]
                )->name(
                    'grupos.docentes.store'
                );

                Route::put(
                    'grupos/{grupo}/docentes/{grupoDocente}',
                    [
                        GrupoDocenteController::class,
                        'update',
                    ]
                )->name(
                    'grupos.docentes.update'
                );

                Route::patch(
                    'grupos/{grupo}/docentes/{grupoDocente}/estado',
                    [
                        GrupoDocenteController::class,
                        'cambiarEstado',
                    ]
                )->name(
                    'grupos.docentes.cambiar-estado'
                );


                /*
                |--------------------------------------------------------------------------
                | Solicitudes de inscripción
                |--------------------------------------------------------------------------
                */

                Route::patch(
                    'solicitudes-inscripcion/{solicitud}/iniciar-revision',
                    [
                        SolicitudInscripcionController::class,
                        'iniciarRevision',
                    ]
                )->name(
                    'solicitudes-inscripcion.iniciar-revision'
                );

                Route::get(
                    'solicitudes-inscripcion/{solicitud}/comprobantes/{comprobante}',
                    [
                        SolicitudInscripcionController::class,
                        'comprobante',
                    ]
                )->name(
                    'solicitudes-inscripcion.comprobantes.show'
                );

                Route::patch(
                    'solicitudes-inscripcion/{solicitud}/aprobar',
                    [
                        SolicitudInscripcionController::class,
                        'aprobar',
                    ]
                )->name(
                    'solicitudes-inscripcion.aprobar'
                );

                Route::patch(
                    'solicitudes-inscripcion/{solicitud}/rechazar',
                    [
                        SolicitudInscripcionController::class,
                        'rechazar',
                    ]
                )->name(
                    'solicitudes-inscripcion.rechazar'
                );

                Route::resource(
                    'solicitudes-inscripcion',
                    SolicitudInscripcionController::class
                )
                    ->parameters([
                        'solicitudes-inscripcion' =>
                            'solicitud',
                    ])
                    ->only([
                        'index',
                        'show',
                    ]);


                /*
                |--------------------------------------------------------------------------
                | Revisión administrativa de pagos
                |--------------------------------------------------------------------------
                */

                Route::prefix('admin/pagos')
                    ->name('admin.pagos.')
                    ->group(function () {

                        Route::get(
                            '/',
                            [
                                PagoAdminController::class,
                                'index',
                            ]
                        )->name('index');

                        Route::get(
                            '{pago}',
                            [
                                PagoAdminController::class,
                                'show',
                            ]
                        )->name('show');

                        Route::get('{pago}/comprobantes/{comprobante}', [ArchivoPortalController::class, 'comprobante'])
                            ->whereNumber(['pago', 'comprobante'])->name('comprobante');

                        Route::post(
                            '{pago}/aprobar',
                            [
                                PagoAdminController::class,
                                'aprobar',
                            ]
                        )->name('aprobar');

                        Route::post(
                            '{pago}/rechazar',
                            [
                                PagoAdminController::class,
                                'rechazar',
                            ]
                        )->name('rechazar');
                    });


                    /*
                    |--------------------------------------------------------------------------
                    | Calificaciones
                    |--------------------------------------------------------------------------
                    */

                    Route::get(
                        'admin/calificaciones',
                        [
                            CalificacionesAdminController::class,
                            'index',
                        ]
                    )->name(
                        'admin.calificaciones.index'
                    );

                    Route::get(
                        'admin/calificaciones/periodos/{periodo}',
                        [
                            CalificacionesAdminController::class,
                            'grupos',
                        ]
                    )->name(
                        'admin.calificaciones.grupos'
                    );

                    Route::get(
                        'admin/calificaciones/grupos/{grupo}',
                        [
                            CalificacionesAdminController::class,
                            'grupo',
                        ]
                    )->name(
                        'admin.calificaciones.grupo'
                    );

                    Route::patch(
                        'admin/calificaciones/{calificacion}/rectificar',
                        [
                            CalificacionesAdminController::class,
                            'rectificar',
                        ]
                    )->name(
                        'admin.calificaciones.rectificar'
                    );

                /*
                |--------------------------------------------------------------------------
                | AQUÍ IRÁN LAS PRÓXIMAS RUTAS DE ADMINISTRACIÓN
                |--------------------------------------------------------------------------
                |
                | Ejemplos:
                |
                | - Matrículas administrativas
                | - Reportes
                | - Historial académico
                | - Calificaciones consolidadas
                | - Evaluaciones docentes
                | - Configuración
                |
                */

            });


        /*
        |--------------------------------------------------------------------------
        |--------------------------------------------------------------------------
        | RUTAS DEL ESTUDIANTE
        |--------------------------------------------------------------------------
        |--------------------------------------------------------------------------
        |
        | TODAS las funcionalidades disponibles para estudiantes
        | deben agregarse únicamente dentro de este bloque.
        |
        */

        Route::middleware('rol:Estudiante')
            ->group(function () {

                /*
                |--------------------------------------------------------------------------
                | INICIO DEL ESTUDIANTE
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'estudiante/inicio',
                    [
                        InicioEstudianteController::class,
                        'index',
                    ]
                )->name(
                    'estudiante.inicio'
                );

                /*
                |--------------------------------------------------------------------------
                | Mi perfil
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'mi-perfil',
                    [
                        MiPerfilController::class,
                        'index',
                    ]
                )->name(
                    'mi-perfil.index'
                );


                /*
                |--------------------------------------------------------------------------
                | Mi matrícula
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'mi-matricula',
                    [
                        MiMatriculaController::class,
                        'index',
                    ]
                )->name(
                    'mi-matricula.index'
                );

                Route::post(
                    'mi-matricula',
                    [
                        MiMatriculaController::class,
                        'store',
                    ]
                )->name(
                    'mi-matricula.store'
                );

                Route::post(
                    'mi-matricula/cambiar-grupo',
                    [
                        MiMatriculaController::class,
                        'cambiarGrupo',
                    ]
                )->name(
                    'mi-matricula.cambiar-grupo'
                );


                /*
                |--------------------------------------------------------------------------
                | Comprobante de matrícula
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'comprobante-matricula',
                    [
                        ComprobanteMatriculaController::class,
                        'index',
                    ]
                )->name(
                    'comprobante-matricula.index'
                );


                /*
                |--------------------------------------------------------------------------
                | Pagos del estudiante
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'pagos',
                    [
                        PagosEstudianteController::class,
                        'index',
                    ]
                )->name(
                    'pagos.index'
                );

                Route::post(
                    'pagos',
                    [
                        PagosEstudianteController::class,
                        'store',
                    ]
                )->name(
                    'pagos.store'
                );


                /*
                |--------------------------------------------------------------------------
                | Estado de cuenta
                |--------------------------------------------------------------------------
                */

                Route::get(
                    'estado-cuenta',
                    [
                        EstadoCuentaController::class,
                        'index',
                    ]
                )->name(
                    'estado-cuenta.index'
                );

                /*
                    |--------------------------------------------------------------------------
                    | Historial académico
                    |--------------------------------------------------------------------------
                    */

                    Route::get(
                        'historial-academico',
                        [
                            HistorialAcademicoController::class,
                            'index',
                        ]
                    )->name(
                        'historial-academico.index'
                    );


                /*
                |--------------------------------------------------------------------------
                | AQUÍ IRÁN LAS PRÓXIMAS RUTAS DEL ESTUDIANTE
                |--------------------------------------------------------------------------
                |
                | Próximos módulos:
                |
                | - Mi perfil
                | - Historial académico
                | - Ajustes de cuenta
                | - Acceso / integración con EDMA Campus
                |
                */

            });


/*
|--------------------------------------------------------------------------
|--------------------------------------------------------------------------
| RUTAS DEL DOCENTE
|--------------------------------------------------------------------------
|--------------------------------------------------------------------------
|
| TODAS las funcionalidades exclusivas del docente
| deberán agregarse únicamente dentro de este bloque.
|
*/

Route::middleware('rol:Docente')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Inicio
        |--------------------------------------------------------------------------
        */

        Route::get(
            'docente/inicio',
            [
                InicioDocenteController::class,
                'index',
            ]
        )->name(
            'docente.inicio'
        );


        /*
        |--------------------------------------------------------------------------
        | Mis grupos
        |--------------------------------------------------------------------------
        */

        Route::get(
            'docente/mis-grupos',
            [
                MisGruposDocenteController::class,
                'index',
            ]
        )->name(
            'docente.mis-grupos.index'
        );
        
        /*
        |--------------------------------------------------------------------------
        | Detalle de grupo
        |--------------------------------------------------------------------------
        */

        Route::get(
            'docente/mis-grupos/{grupo}',
            [
                MisGruposDocenteController::class,
                'show',
            ]
        )->name(
            'docente.mis-grupos.show'
        );

        /*
            |--------------------------------------------------------------------------
            | Calificaciones
            |--------------------------------------------------------------------------
            */

            Route::get(
                'docente/mis-grupos/{grupo}/calificaciones',
                [
                    CalificacionesDocenteController::class,
                    'edit',
                ]
            )->name(
                'docente.calificaciones.edit'
            );

            Route::put(
                'docente/mis-grupos/{grupo}/calificaciones',
                [
                    CalificacionesDocenteController::class,
                    'update',
                ]
            )->name(
                'docente.calificaciones.update'
            );

            /*
            |--------------------------------------------------------------------------
            | Confirmar calificaciones
            |--------------------------------------------------------------------------
            */

            Route::post(
                'docente/mis-grupos/{grupo}/calificaciones/confirmar',
                [
                    CalificacionesDocenteController::class,
                    'confirmar',
                ]
            )->name(
                'docente.calificaciones.confirmar'
            );

            /*
            |--------------------------------------------------------------------------
            | Mi perfil
            |--------------------------------------------------------------------------
            */

            Route::get(
                'docente/mi-perfil',
                [
                    MiPerfilDocenteController::class,
                    'index',
                ]
            )->name(
                'docente.mi-perfil.index'
            );


        /*
        |--------------------------------------------------------------------------
        | AQUÍ IRÁN LAS PRÓXIMAS RUTAS DEL DOCENTE
        |--------------------------------------------------------------------------
        |
        | Próximamente:
        |
        | - Detalle de grupo
        | - Estudiantes matriculados
        | - Carga de calificaciones
        | - Borradores
        | - Confirmación de calificaciones
        | - Documento de respaldo
        | - Mi perfil
        |
        */

    });

});


/*
|--------------------------------------------------------------------------
| Campus virtual
|--------------------------------------------------------------------------
*/

Route::get(
    '/campus',
    [WebsiteController::class, 'campus']
)->name('website.campus');


/*
|--------------------------------------------------------------------------
| EDMA CAMPUS
|--------------------------------------------------------------------------
|
| Entorno visual independiente del Portal. En esta etapa las vistas no
| consultan informacion academica; solo validan layout y navegacion base.
|
*/

Route::prefix('campus-edma')
    ->name('campus.')
    ->group(function () {
        Route::middleware('guest:campus')->group(function () {
            Route::get('/login', [LoginCampusController::class, 'create'])
                ->name('login');

            Route::post('/login', [LoginCampusController::class, 'store'])
                ->name('login.store');
        });

        Route::middleware([
                'campus.auth',
                'credential.current:campus',
                'campus.rol:Docente,Estudiante',
            ])
            ->group(function () {
                Route::get('/cambiar-password', [CambiarPasswordCampusController::class, 'edit'])
                    ->name('password.edit');

                Route::put('/cambiar-password', [CambiarPasswordCampusController::class, 'update'])
                    ->name('password.update');

                Route::post('/logout', [LoginCampusController::class, 'destroy'])
                    ->name('logout');
            });

        Route::middleware([
                'campus.auth',
                'credential.current:campus',
                'campus.rol:Docente,Estudiante',
                'campus.password.change.required',
            ])
            ->group(function () {
                Route::get('/', [InicioCampusController::class, 'inicio'])
                    ->name('inicio');

                Route::get('/mis-aulas', [AulaCampusController::class, 'index'])
                    ->name('aulas');

                Route::get('/aulas/{aulaVirtual}', [AulaCampusController::class, 'show'])
                    ->name('aulas.show');

                Route::put('/aulas/{aulaVirtual}/portada', [\App\Http\Controllers\Campus\PortadaAulaCampusController::class, 'update'])->name('aulas.portada.update');
                Route::get('/aulas/{aulaVirtual}/portada/{archivo}', [\App\Http\Controllers\Campus\PortadaAulaCampusController::class, 'archivo'])->whereNumber('archivo')->name('aulas.portada.archivo');

                Route::get('/aulas/{aulaVirtual}/contenidos', [AulaCampusController::class, 'contenidos'])
                    ->name('aulas.contenidos');

                Route::get('/aulas/{aulaVirtual}/contenidos/importar', [\App\Http\Controllers\Campus\ImportarContenidoCampusController::class, 'index'])->name('aulas.contenidos.importar');
                Route::post('/aulas/{aulaVirtual}/contenidos/importar/resumen', [\App\Http\Controllers\Campus\ImportarContenidoCampusController::class, 'resumen'])->name('aulas.contenidos.importar.resumen');
                Route::post('/aulas/{aulaVirtual}/contenidos/importar', [\App\Http\Controllers\Campus\ImportarContenidoCampusController::class, 'store'])->name('aulas.contenidos.importar.store');

                Route::post('/aulas/{aulaVirtual}/secciones', [AulaSeccionCampusController::class, 'store'])
                    ->name('aulas.secciones.store');

                Route::put('/aulas/{aulaVirtual}/secciones/reordenar', [AulaSeccionCampusController::class, 'reordenar'])
                    ->name('aulas.secciones.reordenar');

                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}', [AulaSeccionCampusController::class, 'update'])
                    ->name('aulas.secciones.update');

                Route::patch('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/estado', [AulaSeccionCampusController::class, 'cambiarEstado'])
                    ->name('aulas.secciones.estado');

                Route::delete('/aulas/{aulaVirtual}/secciones/{aulaSeccion}', [AulaSeccionCampusController::class, 'destroy'])
                    ->name('aulas.secciones.destroy');

                Route::post('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/materiales', [RecursoCampusController::class, 'storeMaterial'])
                    ->name('aulas.materiales.store');
                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/materiales/{aulaContenido}', [RecursoCampusController::class, 'updateMaterial'])
                    ->name('aulas.materiales.update');
                Route::patch('/aulas/{aulaVirtual}/materiales/{aulaContenido}/estado', [RecursoCampusController::class, 'estadoMaterial'])
                    ->name('aulas.materiales.estado');
                Route::get('/aulas/{aulaVirtual}/materiales/{aulaContenido}/archivo', [RecursoCampusController::class, 'descargarMaterial'])
                    ->name('aulas.materiales.descargar');

                Route::post('/aulas/{aulaVirtual}/anuncios', [RecursoCampusController::class, 'storeAnuncio'])
                    ->name('aulas.anuncios.store');
                Route::put('/aulas/{aulaVirtual}/anuncios/{aulaAnuncio}', [RecursoCampusController::class, 'updateAnuncio'])
                    ->name('aulas.anuncios.update');
                Route::patch('/aulas/{aulaVirtual}/anuncios/{aulaAnuncio}/estado', [RecursoCampusController::class, 'estadoAnuncio'])
                    ->name('aulas.anuncios.estado');

                Route::get('/aulas/{aulaVirtual}/calificaciones', [CalificacionCampusController::class, 'index'])
                    ->name('aulas.calificaciones');
                Route::post('/aulas/{aulaVirtual}/bloques', [CalificacionCampusController::class, 'storeBloque'])
                    ->name('aulas.bloques.store');
                Route::put('/aulas/{aulaVirtual}/bloques/{aulaBloque}', [CalificacionCampusController::class, 'updateBloque'])
                    ->name('aulas.bloques.update');
                Route::post('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/actividades', [CalificacionCampusController::class, 'storeActividad'])
                    ->name('aulas.actividades.store');
                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/actividades/{aulaActividad}', [CalificacionCampusController::class, 'updateActividad'])
                    ->name('aulas.actividades.update');
                Route::patch('/aulas/{aulaVirtual}/actividades/{aulaActividad}/estado', [CalificacionCampusController::class, 'estadoActividad'])
                    ->name('aulas.actividades.estado');
                Route::put('/aulas/{aulaVirtual}/actividades/{aulaActividad}/calificaciones', [CalificacionCampusController::class, 'guardarLote'])
                    ->name('aulas.calificaciones.lote');
                Route::put('/aulas/{aulaVirtual}/actividades/{aulaActividad}/matriculas/{matricula}/calificacion', [CalificacionCampusController::class, 'guardarNota'])
                    ->name('aulas.calificaciones.guardar');
                Route::patch('/aulas/{aulaVirtual}/calificaciones/{aulaCalificacion}/publicacion', [CalificacionCampusController::class, 'publicarNota'])
                    ->name('aulas.calificaciones.publicar');

                Route::get('/aulas/{aulaVirtual}/asignaciones', [TareaCampusController::class, 'index'])
                    ->name('aulas.tareas');
                Route::post('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/tareas', [TareaCampusController::class, 'store'])
                    ->name('aulas.tareas.store');
                Route::get('/aulas/{aulaVirtual}/tareas/{aulaTarea}', [TareaCampusController::class, 'show'])
                    ->name('aulas.tareas.show');
                Route::post('/aulas/{aulaVirtual}/tareas/{aulaTarea}/excepciones', [\App\Http\Controllers\Campus\ExcepcionCampusController::class, 'guardarTarea'])
                    ->name('aulas.tareas.excepciones.guardar');
                Route::patch('/aulas/{aulaVirtual}/tareas/{aulaTarea}/excepciones/{excepcion}/revocar', [\App\Http\Controllers\Campus\ExcepcionCampusController::class, 'revocarTarea'])
                    ->whereNumber('excepcion')->name('aulas.tareas.excepciones.revocar');
                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/tareas/{aulaTarea}', [TareaCampusController::class, 'update'])
                    ->name('aulas.tareas.update');
                Route::patch('/aulas/{aulaVirtual}/tareas/{aulaTarea}/estado', [TareaCampusController::class, 'estado'])
                    ->name('aulas.tareas.estado');
                Route::post('/aulas/{aulaVirtual}/tareas/{aulaTarea}/entrega', [TareaCampusController::class, 'entregar'])
                    ->name('aulas.tareas.entregar');
                Route::put('/aulas/{aulaVirtual}/entregas/{aulaVersion}/calificacion', [TareaCampusController::class, 'calificar'])
                    ->name('aulas.tareas.calificar');
                Route::patch('/aulas/{aulaVirtual}/entregas/{aulaVersion}/devolucion', [TareaCampusController::class, 'devolver'])
                    ->name('aulas.tareas.devolver');
                Route::get('/aulas/{aulaVirtual}/entregas/{aulaVersion}/archivos/{aulaEntregaArchivo}', [TareaCampusController::class, 'descargarArchivo'])
                    ->name('aulas.tareas.archivos.descargar');

                Route::get('/aulas/{aulaVirtual}/evaluaciones', [EvaluacionCampusController::class, 'index'])
                    ->name('aulas.evaluaciones');
                Route::get('/aulas/{aulaVirtual}/evaluaciones/nueva', [EvaluacionCampusController::class, 'crear'])
                    ->name('aulas.evaluaciones.crear');
                Route::post('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/evaluaciones', [EvaluacionCampusController::class, 'store'])
                    ->name('aulas.evaluaciones.store');
                Route::get('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}', [EvaluacionCampusController::class, 'show'])
                    ->name('aulas.evaluaciones.show');
                Route::post('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/excepciones', [\App\Http\Controllers\Campus\ExcepcionCampusController::class, 'guardarEvaluacion'])
                    ->name('aulas.evaluaciones.excepciones.guardar');
                Route::patch('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/excepciones/{excepcion}/revocar', [\App\Http\Controllers\Campus\ExcepcionCampusController::class, 'revocarEvaluacion'])
                    ->whereNumber('excepcion')->name('aulas.evaluaciones.excepciones.revocar');
                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/evaluaciones/{aulaEvaluacion}', [EvaluacionCampusController::class, 'update'])
                    ->name('aulas.evaluaciones.update');
                Route::post('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/preguntas', [EvaluacionCampusController::class, 'agregarPregunta'])
                    ->name('aulas.evaluaciones.preguntas.store');
                Route::patch('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/estado', [EvaluacionCampusController::class, 'estado'])
                    ->name('aulas.evaluaciones.estado');
                Route::patch('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/resultados', [EvaluacionCampusController::class, 'liberarResultados'])
                    ->name('aulas.evaluaciones.resultados');
                Route::post('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/intentos', [EvaluacionCampusController::class, 'iniciar'])
                    ->name('aulas.evaluaciones.iniciar');
                Route::get('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/intentos/{aulaIntento}', [EvaluacionCampusController::class, 'intento'])
                    ->name('aulas.evaluaciones.intento');
                Route::put('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/intentos/{aulaIntento}/preguntas/{aulaPreguntaIntento}', [EvaluacionCampusController::class, 'guardarRespuesta'])
                    ->name('aulas.evaluaciones.respuestas.guardar');
                Route::get('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/preguntas/{aulaPregunta}/apoyo/{tipo}/{vinculo}', [\App\Http\Controllers\Campus\ArchivoEvaluacionCampusController::class, 'apoyo'])
                    ->whereIn('tipo', ['pregunta', 'estimulo', 'opcion'])->whereNumber('vinculo')->name('aulas.evaluaciones.apoyo');
                Route::get('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/intentos/{aulaIntento}/evidencias/{aulaArchivoIntento}', [\App\Http\Controllers\Campus\ArchivoEvaluacionCampusController::class, 'evidencia'])
                    ->name('aulas.evaluaciones.evidencia');
                Route::post('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/intentos/{aulaIntento}/finalizar', [EvaluacionCampusController::class, 'finalizar'])
                    ->name('aulas.evaluaciones.finalizar');
                Route::put('/aulas/{aulaVirtual}/evaluaciones/{aulaEvaluacion}/respuestas/{aulaPreguntaIntento}/calificar', [EvaluacionCampusController::class, 'calificar'])
                    ->name('aulas.evaluaciones.calificar');

                Route::get('/aulas/{aulaVirtual}/asistencia', [AsistenciaCampusController::class, 'index'])
                    ->name('aulas.asistencia');
                Route::post('/aulas/{aulaVirtual}/asistencia/generar', [AsistenciaCampusController::class, 'generar'])
                    ->name('aulas.asistencia.generar');
                Route::post('/aulas/{aulaVirtual}/asistencia', [AsistenciaCampusController::class, 'store'])
                    ->name('aulas.asistencia.store');
                Route::get('/aulas/{aulaVirtual}/asistencia/{aulaSesion}', [AsistenciaCampusController::class, 'show'])
                    ->name('aulas.asistencia.show');
                Route::put('/aulas/{aulaVirtual}/asistencia/{aulaSesion}', [AsistenciaCampusController::class, 'registrar'])
                    ->name('aulas.asistencia.registrar');
                Route::patch('/aulas/{aulaVirtual}/asistencia/{aulaSesion}/cancelar', [AsistenciaCampusController::class, 'cancelar'])
                    ->name('aulas.asistencia.cancelar');

                Route::get('/aulas/{aulaVirtual}/foros', [ForoCampusController::class, 'index'])
                    ->name('aulas.foros');
                Route::post('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/foros', [ForoCampusController::class, 'store'])
                    ->name('aulas.foros.store');
                Route::get('/aulas/{aulaVirtual}/foros/{aulaForo}', [ForoCampusController::class, 'show'])
                    ->name('aulas.foros.show');
                Route::put('/aulas/{aulaVirtual}/secciones/{aulaSeccion}/foros/{aulaForo}', [ForoCampusController::class, 'update'])
                    ->name('aulas.foros.update');
                Route::patch('/aulas/{aulaVirtual}/foros/{aulaForo}/estado', [ForoCampusController::class, 'estado'])
                    ->name('aulas.foros.estado');
                Route::post('/aulas/{aulaVirtual}/foros/{aulaForo}/participaciones', [ForoCampusController::class, 'participar'])
                    ->name('aulas.foros.participar');
                Route::put('/aulas/{aulaVirtual}/foros/participaciones/{aulaParticipacion}', [ForoCampusController::class, 'editarParticipacion'])
                    ->name('aulas.foros.participaciones.editar');
                Route::patch('/aulas/{aulaVirtual}/foros/participaciones/{aulaParticipacion}/retirar', [ForoCampusController::class, 'retirarParticipacion'])
                    ->name('aulas.foros.participaciones.retirar');
                Route::patch('/aulas/{aulaVirtual}/foros/participaciones/{aulaParticipacion}/moderar', [ForoCampusController::class, 'moderar'])
                    ->name('aulas.foros.participaciones.moderar');

                Route::get('/asignaciones', [AsignacionCampusController::class, 'index'])
                    ->name('asignaciones');

                Route::get('/calendario', [CalendarioCampusController::class, 'index'])
                    ->name('calendario');

                Route::get('/aulas/{aulaVirtual}/reportes', [ReporteCampusController::class, 'index'])
                    ->name('aulas.reportes');
                Route::get('/aulas/{aulaVirtual}/reportes/{tipo}.csv', [ReporteCampusController::class, 'exportar'])
                    ->name('aulas.reportes.exportar');
                Route::get('/aulas/{aulaVirtual}/reportes/{tipo}.{formato}', [ReporteCampusController::class, 'exportar'])
                    ->whereIn('formato', ['xlsx', 'pdf'])->name('aulas.reportes.documento');

                Route::view('/perfil', 'campus.perfil')
                    ->name('perfil');
            });
    });


/*
|--------------------------------------------------------------------------
| Comandos útiles de desarrollo
|--------------------------------------------------------------------------
|
| npm run dev
| php artisan storage:link
| php artisan optimize:clear
|
|--------------------------------------------------------------------------
| Primer usuario administrador de pruebas
|--------------------------------------------------------------------------
|
| php artisan tinker
|
| $rol = App\Models\Rol::where(
|     'nombre',
|     'Administrador'
| )->first();
|
| $user = App\Models\User::create([
|     'persona_id' => null,
|     'username' => 'ADMIN-EDMA',
|     'email' => null,
|     'password' => 'Edma2026*',
|     'debe_cambiar_password' => true,
|     'activo' => true,
|     'ultimo_acceso_at' => null,
| ]);
|
| $user->roles()->attach($rol->id);
|
| $user->load('roles');
|
| exit
|
|--------------------------------------------------------------------------
| Credenciales temporales del usuario de pruebas
|--------------------------------------------------------------------------
|
| Usuario:    EDMA-2026-00006
| Contraseña: T4penade.
|
*/
