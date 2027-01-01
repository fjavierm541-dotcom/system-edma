# Portal EDMA · P01.3-B · Sesiones, revocación y cambios de permisos

## 31 de diciembre de 2026 · Cierre técnico y duración aprobada

Portal y Campus aplican 120 minutos de inactividad y un máximo absoluto de 720 minutos por autenticación. En config/session.php, inactividad determina la ventana renovable y lifetime fija el máximo y la duración del contenedor compartido. La cookie debe cubrir el período completo porque las respuestas verificadas ordinarias omiten su reemisión. La duración física de sesión también cambia para visitantes. La cookie por sí sola no acredita vigencia.

Cada ingreso incluye el límite absoluto en los datos autenticados por HMAC de ese guard. El vínculo vence en el menor de los dos plazos. La actualización condicional solo avanza expira_en si sigue vigente la misma huella. No inserta, no acorta ni supera el límite firmado. Al alcanzar cualquiera de los límites se exige ingreso. Las rotaciones conservan ambos plazos. Las evidencias anteriores sin límite requieren reautenticación y la instalación debe ser simultánea.

Se reconoce navegación de documento activada por la persona mediante Sec-Fetch-User, Mode y Dest y guardados efectivos de respuestas y notas en lote. Se excluyen precargas, sondeos, tráfico ordinario de fondo y respuestas con errores de validación. Las cabeceras clasifican actividad y nunca sustituyen autorización. Verificar su llegada por HTTPS y proxy en navegadores reales. Sin esas señales la navegación no renueva. Escribir sin contactar al servidor tampoco renueva.

El [seguimiento B-T22 a B-T35 y P01.3-C](PORTAL-EDMA.md) distingue pruebas locales y requisitos de infraestructura. El cierre técnico no autoriza producción.

## 30 de diciembre de 2026 · Implementación funcional coordinada

Se integró la revocación en Portal y Campus utilizando las tres ampliaciones ya aplicadas. La activación operativa requiere transición conjunta y validación en infraestructura equivalente. Las descripciones de diagnóstico y del estado estructural previo se mantienen como antecedentes. [Resultados y seguimiento](PORTAL-EDMA.md).

### Controles implementados

- El ingreso exige credenciales válidas, cuenta activa y rol habilitado. SesionInstitucional vuelve a comprobar la credencial y versión bajo bloqueo antes de emitir. Solo ese proceso crea un vínculo. Las sesiones heredadas sin evidencia deben volver a identificarse. Remember Me permanece sin habilitar.
- El identificador compartido, el guard, la cuenta, su versión y las tuplas de roles quedan ligados mediante HMAC-SHA256 binario. Se deriva en memoria una clave de propósito separado por guard desde la clave de cifrado de Laravel mediante HKDF. No hay claves en el código ni nuevas variables de entorno. Rotar la clave institucional invalida los vínculos. Todos los nodos deben coincidir en clave y formato.
- Cada vínculo recibe un límite absoluto al ingresar. La política del 31 de diciembre sustituye el límite provisional. Rotar no renueva ese plazo. Las salidas vencen solo el vínculo local correspondiente. El comando manual `php artisan edma:vinculos-expirados` solo cuenta. La opción `--aplicar` retira como máximo 500 filas vencidas por ejecución. Sin programación automática. No se ejecutó la eliminación sobre datos existentes.
- VersionaSeguridad serializa los cambios efectivos de estado, contraseña y nombre de rol con bloqueo de fila y transacción. Solo usar escrituras de instancia Eloquent para estas mutaciones. Las actualizaciones masivas, SQL directo o restauraciones de filas externas omiten este mecanismo. La reasignación debe crear una nueva fila de role_user.
- La autorización compara cuenta, marca de clave, versión, id y vigencia del rol, id de asignación y vínculo. PermisosSesion comparte el resultado exclusivamente en la petición y por usuario y guard. Se preservan los controles contextuales. Las escrituras protegidas mantienen el bloqueo de usuario, asignaciones, roles y vínculo dentro de la transacción. Las lecturas vuelven a comprobar la vigencia del vínculo antes de guardar la respuesta.
- IniciarSesionCoordinada utiliza bloqueo nativo en las rutas web, con espera máxima de 10 segundos y concesión de 120 segundos. Ante contención agotada se responde 409. Se suprime la publicación de cookies anteriores en respuestas ordinarias verificadas. Una actualización condicional de la huella protege la rotación. Una escritura de archivo rezagada no puede recrear el vínculo en MySQL. Un formulario con CSRF obsoleto recibe 419 sin reenvío automático.

### Transición pendiente

Actualizar juntos todos los nodos, sin mezclar versiones, y comunicar el nuevo ingreso. Validar el almacén compartido de sesiones y bloqueos, reloj, tiempos de espera, protección de claves, cookies HTTPS y carga de imágenes. Un fallo entre MySQL y el guardado de sesión puede exigir reautenticación. No hay atomicidad distribuida entre base, archivos y navegador. No se ha cambiado la configuración de infraestructura. GET /api/user permanece fuera de este mecanismo, pendiente de decisión específica.

<details>
<summary>Archivos de implementación y pruebas de P01.3-B</summary>

- `app/Console/Commands/DepurarVinculosSesion.php`
- `app/Exceptions/Handler.php`
- `app/Http/Controllers/Auth/CambiarPasswordController.php`
- `app/Http/Controllers/Auth/LoginController.php`
- `app/Http/Controllers/Campus/Auth/CambiarPasswordCampusController.php`
- `app/Http/Controllers/Campus/Auth/LoginCampusController.php`
- `app/Http/Controllers/Campus/InicioCampusController.php`
- `app/Http/Controllers/Portal/ArchivoPortalController.php`
- `app/Http/Controllers/Portal/AulaVirtualAdminController.php`
- `app/Http/Controllers/Portal/CalificacionesAdminController.php`
- `app/Http/Controllers/Portal/CalificacionesDocenteController.php`
- `app/Http/Controllers/Portal/ComprobanteMatriculaController.php`
- `app/Http/Controllers/Portal/DocumentoPersonaController.php`
- `app/Http/Controllers/Portal/EstadoCuentaController.php`
- `app/Http/Controllers/Portal/HistorialAcademicoController.php`
- `app/Http/Controllers/Portal/InicioDocenteController.php`
- `app/Http/Controllers/Portal/InicioEstudianteController.php`
- `app/Http/Controllers/Portal/MiMatriculaController.php`
- `app/Http/Controllers/Portal/MiPerfilController.php`
- `app/Http/Controllers/Portal/MiPerfilDocenteController.php`
- `app/Http/Controllers/Portal/MisGruposDocenteController.php`
- `app/Http/Controllers/Portal/PagoAdminController.php`
- `app/Http/Controllers/Portal/PagosEstudianteController.php`
- `app/Http/Controllers/Portal/SolicitudInscripcionController.php`
- `app/Http/Controllers/Portal/UsuarioController.php`
- `app/Http/Kernel.php`
- `app/Http/Middleware/IniciarSesionCoordinada.php`
- `app/Http/Middleware/VerificarAccesoPortal.php`
- `app/Http/Middleware/VerificarCredencialVigente.php`
- `app/Http/Middleware/VerificarRol.php`
- `app/Http/Middleware/VerificarRolCampus.php`
- `app/Http/Requests/AprobarPagoRequest.php`
- `app/Http/Requests/GuardarCalificacionesGrupoRequest.php`
- `app/Http/Requests/RechazarPagoRequest.php`
- `app/Http/Requests/RectificarCalificacionRequest.php`
- `app/Http/Requests/StoreMatriculaRequest.php`
- `app/Http/Requests/StorePagoEstudianteRequest.php`
- `app/Models/Concerns/VersionaSeguridad.php`
- `app/Models/Rol.php`
- `app/Models/User.php`
- `app/Providers/AuthServiceProvider.php`
- `app/Services/Campus/Aulas/ResolverActorCampusService.php`
- `app/Services/Portal/AccesoPortal.php`
- `app/Services/Seguridad/PermisosSesion.php`
- `app/Services/Seguridad/SesionInstitucional.php`
- `config/session.php`
- `resources/views/campus/perfil.blade.php`
- `resources/views/components/campus/navbar.blade.php`
- `resources/views/components/portal/navbar.blade.php`
- `resources/views/components/portal/sidebar.blade.php`
- `resources/views/portal/usuarios/index.blade.php`
- `tests/Feature/CampusAutenticacionIndependienteTest.php`
- `tests/Feature/PortalAccesoTest.php`
- `tests/Feature/PortalArchivosPrivadosTest.php`
- `tests/TestCase.php`

</details>

## 30 de diciembre de 2026 · Antecedente estructural

Se aplicó en `system_edma` la [ampliación estructural y su diccionario](PORTAL-P01.3-B-DISENO-BD.md) tras las tres pruebas estructurales superadas en testing con 104 aserciones. **La revocación funcional aún no está implementada.** El diseño aprobado sustituye el vínculo único por navegador por un vínculo independiente por guard autenticado.

### Reglas pendientes de implementación coordinada

- Incrementar atómicamente las versiones en la transacción de cada cambio efectivo de seguridad. Comparar usuario, versión de cuenta, rol, versión de rol e identificador de asignación de role_user. Revalidar credencial, versiones, permisos y pertenencia en operaciones sensibles.
- Vincular cada huella HMAC-SHA256 inequívocamente al guard, a la identidad y al identificador físico vigente. Al rotar el identificador compartido, coordinar todos los vínculos que sigan vigentes sin extender sus vencimientos. Una salida parcial debe preservar la otra identidad legítima.
- Rechazar vínculos inexistentes o vencidos. Solo un ingreso legítimo puede crear un vínculo. Una escritura tardía no puede recrearlo y una respuesta atrasada no debe sustituir la cookie vigente. Rechazar sesiones heredadas sin evidencia y exigir nueva autenticación. Mantener deshabilitado Remember Me.
- Coordinar Portal y Campus antes de activar los controles en todos los nodos. Probar por separado concurrencia y respuestas fuera de orden, rotación con ambos guards y CSRF, y reautenticación tras revocación o elevación de privilegios. Comprobar identificadores anteriores, límites de expiración y cuentas compartidas o diferentes. La validación estructural no cubre estas garantías.

## Antecedente del 29 de diciembre de 2026

El diagnóstico original se conserva a continuación. Prevalece el estado del 30 de diciembre.

29 de diciembre de 2026 · Diagnóstico y diseño para aprobación. P01.3-A cerrado con sus observaciones. Ninguna medida de B está implementada. [Lista maestra](PORTAL-EDMA.md) · [Propuesta para Diseño de Base de Datos](PORTAL-P01.3-B-DISENO-BD.md)

## Decisión recomendada

Mantener los dos guards de Laravel, validar la vigencia institucional en MySQL y acotar cada guard a los permisos con los que se autenticó. Un cambio de estado de la cuenta revoca sus sesiones en todos los dispositivos. Un cambio de rol solo afecta a la concesión modificada. El cierre voluntario afecta al guard de ese navegador. Cada petición protegida debe demostrar las tres condiciones antes de autorizar operaciones. El control de pertenencia a cada recurso sigue siendo obligatorio.

## Evidencia observada

- Laravel 10.50.2 y Sanctum 3.3.3 instalados. Desarrollo declara sesiones y caché en archivos, 120 minutos de inactividad, cookie HTTP-only y SameSite Lax. La opción de cookie segura queda a configuración del servidor. No se certifica producción. Los archivos locales pueden sobrevivir a un reinicio, pero no constituyen un registro de revocación entre nodos.
- `config/auth.php`, `config/session.php` y `app/Http/Kernel.php` confirman dos guards con proveedor users, un contenedor de sesión Laravel y un token CSRF compartido. Las identidades, marcas de contraseña y destinos están separados. Véanse las decisiones de independencia en [DECISIONES-CAMPUS.md](DECISIONES-CAMPUS.md).
- Las 133 rutas protegidas revisadas en A comprueban el acceso vigente del Portal. Campus comprueba su propio guard y roles activos. Se consulta el estado presente, sin memoria de transiciones intermedias. Un navegador inactivo durante una desactivación y reactivación puede conservar su autenticación. Un permiso nuevo puede aparecer al volver a consultar los roles.
- `UsuarioController::cambiarEstado` invierte el estado actual. Proponer una transición explícita al estado deseado, con control de concurrencia e idempotencia. Una repetición de la misma orden no debe reactivar accidentalmente la cuenta. Revisar también `restablecerPassword`, la creación con `attach` y la asignación en `AprobarSolicitudInscripcionService` con `syncWithoutDetaching`. No se propone una interfaz para gestionar roles.
- `VerificarCredencialVigente` refresca la cuenta, compara la contraseña almacenada por guard y expulsa ante discrepancia. Si falta la marca, la toma del usuario vigente. Además vuelve a escribirla tras una respuesta autenticada. Ninguno de estos dos últimos pasos demuestra que el guard se autenticó con la nueva credencial.
- Se revisaron las migraciones y los metadatos de MySQL en lectura. Existen `users.activo`, `roles.activo`, `role_user.id`, la pareja única usuario-rol y `users.remember_token`. No se observó tabla de sesiones de Laravel en el inventario revisado. No se encontró uso explícito de «recordarme» en los inicios de sesión. Conservarlo deshabilitado, especialmente mientras una restauración automática no pueda acreditar versiones y permisos.

## B.1 · Alternativas

| Alternativa | Seguridad y limitaciones | Complejidad y mantenimiento |
| --- | --- | --- |
| Estado actual, hash de contraseña y regeneración local | Detecta la desactivación si se observa y la sustitución de contraseña. No distingue una reactivación intermedia ni revoca otros dispositivos por estado. | Baja. Mantener como base. |
| Marcas de tiempo existentes o remember_token | Último acceso y cambios ordinarios alteran fechas. El token de recuerdo tiene otro ciclo de vida. No diferencian concesiones de forma fiable. | Baja inicial, alto riesgo de cierres incorrectos. Descartar. |
| Eliminar archivos o usar sesiones en base de datos por user_id | El gestor estándar registra un solo usuario en una sesión que puede contener dos. Eliminar la sesión completa puede desconectar al otro. No cubre permisos nuevos o escrituras tardías por sí solo. | Media. Útil como transporte compartido, insuficiente como política. |
| Redis o caché como registro de versiones | Se perdería evidencia al vaciar una caché sin persistencia. Rechazar ante ausencia evita concesiones indebidas, pero puede expulsar a todos. Un Redis persistente exigiría durabilidad y coordinación transaccional con MySQL. | Media o alta. Evitar dependencia adicional como autoridad. |
| Versión única por usuario para cualquier cambio | Revoca todos los dispositivos. Un cambio parcial expulsa también roles válidos y exige actualizar muchas cuentas ante un cambio global. | Media. Demasiado amplia para multirrol. |
| Versiones por cuenta y rol, identidad de asignación y control de identificador | Detecta cambios entre solicitudes y permite conservar permisos intactos. Requiere escritores coordinados y protección de la rotación frente a carreras. | Media. Recomendada con la infraestructura actual. |
| Registro completo por dispositivo, usuario y guard | Permite cierre remoto selectivo y auditoría. No evita por sí mismo que se amplíen los roles. | Alta. Posponer hasta que exista un requisito de gestión por dispositivo. |

La opción recomendada conserva MySQL como autoridad común a todos los nodos. Una pérdida de la caché nunca restablece permisos. Si se pierde el contenido de sesión, exigir login. Si la autoridad de vigencia no responde, denegar la operación sin conceder acceso por datos anteriores, devolver un error temporal y no borrar identidades ajenas. En producción multinodo se requiere un almacén de sesión compartido y consistente. Las lecturas de autorización deben usar el primario o una garantía equivalente de lectura tras escritura.

## B.2 · Regla de autorización efectiva

En login, tras validar la credencial, confirmar en una lectura coherente del servidor el usuario activo, su versión y sus concesiones activas admitidas por el guard. Si la contraseña o el estado cambian entre la verificación y la emisión, cancelar o repetir de forma segura. Nunca unir una contraseña ya sustituida con la versión posterior.

Guardar por guard el usuario y versión, formato de marca, evidencia de credencial y conjunto de tuplas de rol, asignación y versión. En cada petición contrastar con el estado vigente. Solo pasan las tuplas presentes e idénticas en los dos conjuntos. Un resultado vacío cierra ese guard. Para un área fuera del conjunto devolver 403 si quedan otros permisos. Respetar el orden de inicio propio de cada sistema. Una nueva autenticación explícita en ese guard reconstruye el conjunto. El flujo podrá utilizar la salida y nuevo ingreso existentes sin nueva interfaz de roles. Un cambio de clave no amplía automáticamente dicho conjunto.

| Evento | Sesión anterior |
| --- | --- |
| Desactivar la cuenta y volver a activarla | Versiones diferentes. Exigir login en todos los dispositivos y en ambos guards de esa cuenta. |
| Añadir un rol, incluido Administrador | Conservar los anteriores vigentes. El nuevo solo tras volver a identificarse. |
| Retirar un rol | Denegar ese ámbito en la petición siguiente. Mantener los demás. |
| Retirar y reasignar el mismo rol | La nueva asignación tiene otro id. No reactivar la concesión anterior. |
| Desactivar y reactivar un rol global entre peticiones | Cambia su versión incluso si vuelve a figurar activo. Requerir login para esa concesión en todos los afectados. |
| Retirar el último rol permitido por el guard | Terminar la autenticación correspondiente. Un rol nuevo no sustituye al perdido en una sesión antigua. |
| Cambiar o restablecer la contraseña | Invalidar sesiones anteriores de esa cuenta. Solo el cambio propio verificado puede conservar la sesión que lo realizó. Al restablecer, exigir login y cambio temporal. |
| Cerrar voluntariamente un sistema | Cerrar exclusivamente el guard elegido en ese navegador, conservando la otra identidad vigente. |

**Punto indispensable.** No basta con filtrar el menú o comprobar el rol de la ruta. Una cuenta con un rol previo válido podría adquirir el nuevo en un controlador o política que consulte solo los roles actuales. El inicio, las fotografías compartidas, el acceso administrativo, las políticas, la resolución del actor de Campus y los demás puntos que conceden privilegios deben respetar el conjunto efectivo. Mantener los métodos del modelo con su significado actual y proporcionar el contexto de autorización por guard y solicitud. Si una ruta no puede cumplir este límite, denegar la operación hasta completar la integración.

## B.3 · Marcas de credenciales

Emitir una marca solo tras login verificado y renovarla solo tras un cambio de contraseña propio confirmado. Retirar el relleno automático y la actualización genérica posterior a la respuesta. Una marca ausente, incompleta, de otra identidad, con versión obsoleta o formato desconocido exige finalizar ese guard, limpiar credencial, concesiones y destino asociado, y responder 401 JSON o redirigir a su login con aviso formal. Conservar los mensajes genéricos para visitantes.

Excluir el formulario de login del control de vigencia. La salida debe poder limpiar incluso un estado inconsistente. Destinos antiguos no deben volver a conducir a una zona prohibida. Una cuenta temporal con evidencia válida conserva acceso al cambio obligatorio y la salida. Tras actualizar, las sesiones heredadas sin formato demostrable requieren nuevo ingreso una vez por guard. Informar del corte y evitar despliegues mixtos que vuelvan a emitir marcas antiguas.

## B.4 · Identificadores, concurrencia y CSRF

En el código instalado de Laravel, `SessionGuard::updateSession` llama a `migrate(true)` al autenticar. Ambos logins regeneran después la sesión. `Store::regenerate()` cambia identificador y token CSRF, con destrucción anterior desactivada por defecto. `regenerate(true)` solicita también destruir el registro anterior. `invalidate()` vacía el contenido completo antes de migrar. `logoutCurrentDevice()` retira la autenticación del guard actual sin rotar el token de recuerdo del usuario. `logout()` puede rotarlo. Ninguno reemplaza la revocación institucional.

Actualmente las salidas regeneran sin exigir destrucción anterior y algunos caminos repiten la renovación CSRF. Campus vuelve a autenticar al cambiar la clave. El cambio web no rota explícitamente. No se encontró bloqueo de sesión habilitado en las rutas revisadas. Laravel permite [solicitudes concurrentes y bloqueo por sesión](https://laravel.com/docs/10.x/session#session-blocking). Aplicar la recomendación de [OWASP sobre renovación tras cambios de privilegios](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#renew-the-session-id-after-any-privilege-level-change).

### Protocolo propuesto

1. Coordinar las transiciones por navegador desde la lectura de sesión hasta su guardado. Considerar bloqueo Laravel con proveedor de bloqueos atómicos común a todos los nodos. Bloquear solo la ruta de salida no coordina otras que escriben en la misma sesión. Evitar serializar innecesariamente descargas largas y medir la cola de fotografías. Ante espera agotada no procesar sin bloqueo.
2. En login, cambio de identidad, salida, revocación observada o cambio de clave, coordinar las rotaciones que ya hace Laravel. Obtener el identificador original antes de autenticar. Conservar exclusivamente el contexto vigente del otro guard, retirar marcas del guard afectado y renovar identificador destruyendo el anterior y renovando CSRF. Evitar `invalidate()` global mientras quede otra identidad. No duplicar renovaciones automáticas.
3. Comprobar el vínculo persistente antes de autorizar y al confirmar la transición. Un identificador viejo no puede generar un vínculo nuevo salvo login legítimo desde contexto limpio. Rechazar una respuesta atrasada sin reemplazar la cookie nueva ni revocar el vínculo vencedor. Si se perdió el bloqueo de caché, la comparación persistente continúa siendo obligatoria. Un archivo recreado con el identificador antiguo nunca debe autorizar. El navegador puede necesitar volver a identificarse ante una pérdida real de sesión.
4. Para operaciones sensibles, volver a validar la cuenta, las versiones y la pertenencia en la transacción de escritura, bloqueando filas relevantes en orden uniforme con los escritores de seguridad. Evitar lecturas obsoletas de réplica o de una instantánea previa. Si la revocación se confirma primero, la operación no debe confirmarse. Si la operación terminó primero, no hay revocación retroactiva. No mantener bloqueos SQL durante transferencias. Revalidar antes de iniciar una entrega privada. Los bytes ya entregados no se pueden retirar.
5. Un formulario abierto de cualquiera de los sistemas puede quedar con CSRF anterior y recibir 419. Ofrecer «Su sesión cambió. Recargue la página y vuelva a intentarlo». Conservar solo entradas permitidas, sin contraseñas. No reenviar automáticamente pagos, inscripciones, notas ni otros cambios. La identidad legítima del segundo guard debe seguir operativa al recargar.

## B.5 · Componentes e impacto que requieren aprobación

| Intervención prevista | Motivo y regresión |
| --- | --- |
| VerificarCredencialVigente y servicio compartido de vigencia | Emisión y rechazo de marcas, versiones y separación de claves. Probar marca ausente y cambio de contraseña cruzado. |
| LoginController, LoginCampusController, ambos controladores de cambio de clave y salidas | Emitir evidencia y coordinar rotación. Probar dos identidades y cambio temporal en ambos sentidos. |
| VerificarAccesoPortal, AccesoPortal, VerificarRol y autorizaciones específicas | Impedir concesiones nuevas en rutas, inicio y descargas sin perder roles restantes. |
| VerificarRolCampus, InicioCampusController, ResolverActorCampusService y autorizaciones de recursos | Evitar que un nuevo rol cambie automáticamente el actor o abra grupos adicionales. Conservar reglas de pertenencia y permisos propios de Campus. |
| UsuarioController, escritores de credencial, estado y roles | Coordinar versiones con cada mutación. Revisar asignaciones de altas y aprobaciones sin alterar reglas académicas. |
| Integración con StartSession, configuración de sesiones y rutas | Coordinar guardado, bloqueo, cookies y rotación sin editar vendor. Comprobar 419, concurrencia y latencia. |

Será necesaria aprobación específica para las intervenciones compartidas y de Campus antes de modificar código. La revisión de Bolsa se limita a comprobar que su permiso adicional sigue vigente. No se propone editar ese módulo.

## Sanctum y GET /api/user

La ruta de `routes/api.php` conserva la forma del ejemplo estándar de Laravel. Devuelve directamente el usuario autenticado. No se hallaron llamadas en aplicaciones, vistas, recursos compilados ni pruebas revisadas, ni emisión explícita de tokens o flujo propio de revocación. La tabla de desarrollo contiene **0 tokens** según recuento en transacción de solo lectura. El único registro local de acceso encontrado contenía 30.786 líneas y ninguna coincidencia con la ruta. Esta muestra no acredita la ausencia de consumidores externos, registros rotados o integraciones futuras.

`User` incluye HasApiTokens. Sanctum consulta el guard web si hay identidad disponible y admite tokens personales. El middleware de SPA con estado aparece comentado en el grupo API. La expiración global está en null y el guard valida vencimientos individuales cuando existen. No se observó comprobación de cuenta activa, rol efectivo o versión institucional en esa ruta. Un token válido podría conservar acceso a la identidad de una cuenta desactivada. El cierre web no lo revoca automáticamente. No se invocó la ruta, pues el guard puede actualizar last_used_at.

**Recomendación pendiente.** Confirmar contratos y accesos de infraestructura con los responsables antes de retirar únicamente la ruta si carece de consumidores. No desinstalar Sanctum por esa decisión. Si se conserva, limitar los campos de respuesta, exigir cuenta vigente y permiso específico, definir caducidad y [revocación de tokens de Sanctum](https://laravel.com/docs/10.x/sanctum#revoking-tokens) ante desactivación o sustitución de credenciales. La reactivación no debe rehabilitar tokens anteriores. Requerir aprobación independiente. No se alteró la ruta.

## Rendimiento

En B de almacenamiento, antes de P01.3-A, quince GET internos de fotografías generaron 47 consultas en 114 ms. No es una medición posterior a A. Por inspección, AccesoPortal realiza entre una y tres consultas de rol por petición. Para un administrador que consulta quince fotos esto añade previsiblemente quince consultas en esa rama. ArchivoPortalController vuelve a preguntar por Administración y puede comprobar titularidad y perfil. Las rutas de área añaden VerificarRol y algunos controladores repiten la consulta. No se ha medido el nuevo tiempo.

Proponer una consulta de roles con ids de relación, estado y versión por usuario y guard, reutilizada en memoria solo durante la solicitud. Filtrar allí las concesiones vigentes. No conservar autorizaciones resueltas entre solicitudes, workers o usuarios. Invalidar el contexto en cambios internos y revalidar en escrituras críticas. Cada GET de imagen sigue siendo una petición independiente. Medir número de consultas por página y fotografía, duración, percentil 95, esperas del bloqueo y carga con 15, 50 y 100 fotos bajo condiciones comparables, sin desactivar controles privados.

## Plan de implementación sujeto a autorización

1. Aprobar semántica de concesiones, alcance compartido, estrategia ante sesiones heredadas y tratamiento de Sanctum. Someter la [propuesta estructural](PORTAL-P01.3-B-DISENO-BD.md) a la conversación de Diseño de Base de Datos.
2. Tras aprobación técnica y estructural independiente, preparar persistencia y coordinar todos los escritores. Validar en entorno aislado antes de activar lectores.
3. Integrar login y verificación por guard, resolución de roles y autorizaciones específicas en ambos sistemas como un cambio coordinado. Cubrir obligatoriamente sus caminos de salida y contraseña. Mantener los cambios funcionales de contraseña de C fuera de B.
4. Validar rotación, concurrencia, latencia y degradación segura en infraestructura equivalente. Planificar corte coordinado, comunicación y recuperación sin rehabilitar sesiones antiguas. Ningún despliegue autorizado en esta intervención.

## Matriz de pruebas a preparar tras autorización

**Aisladas y reversibles.** Antes de escribir, verificar configuración efectiva, MySQL system_edma_testing, cuenta exclusiva edma_testing, denegación sobre desarrollo, FK, reversión y discos simulados. Usar dos clientes con cookies independientes y credenciales ficticias.

| Caso | Resultado exigido |
| --- | --- |
| Desactivar y reactivar entre solicitudes, dos clientes y ambos guards | Los cuatro accesos anteriores quedan rechazados. Un nuevo login funciona. |
| Retirar y reasignar el mismo rol, también en el mismo segundo | Cambia el id de asignación. Los restantes permisos siguen válidos. |
| Desactivar y reactivar rol global con varias cuentas | Ninguna concesión antigua de ese rol revive. Otras continúan. |
| Conceder Administración a un estudiante | Ni URL, ni foto ajena, ni permiso adicional, ni acción directa se habilitan antes de reautenticarse. |
| Retirar el último rol, añadir otro antes de la petición | Cerrar el guard sin permisos originales. HTML sin ciclo y JSON 401. |
| Marca ausente, inválida, heredada o de otro usuario | Rechazar sin reconstruirla, preservar el otro guard válido y el cambio obligatorio tras ingreso legítimo. |
| Salida voluntaria en ambas direcciones, misma y diferente cuenta | Identificador anterior rechazado. La otra identidad sigue autorizada con la cookie nueva. |
| Cambio de contraseña en ambos sentidos y restablecimiento administrativo | Revocar demás sesiones de la cuenta. No revocar otra cuenta. Mantener obligación temporal. |
| Acceso documental y regresión | Verificar fotografía propia y ajena, documento, descarga, comprobante y fallos de pertenencia. Repetir PortalAccesoTest, CampusAutenticacionIndependienteTest, PortalArchivosPrivadosTest y regresiones de permisos de Campus y Bolsa. Distinguir ERR-24. |

**Infraestructura equivalente y autorización separada.** Usar una instalación desechable con datos ficticios, HTTPS, gestión real de cookies, CSRF habilitado, almacén objetivo y procesos independientes. Estas garantías no se demuestran con la sesión array ni una sola transacción exterior.

- Abrir dos pestañas, cambiar de guard y rotar. Comprobar que el envío antiguo recibe 419 sin escritura, que recargar permite continuar y que el identificador anterior no recupera acceso en ninguna dirección.
- Sincronizar salida y GET lento, dos logins, cambio de contraseña y escritura sensible, pérdida del bloqueo y respuestas en orden inverso. Verificar transición única, ausencia de restauración por respuesta tardía y ausencia de desconexión innecesaria del otro usuario.
- Confirmar cambios en varios nodos, reiniciar procesos, vaciar solo la caché de prueba, perder una sesión, simular retraso de réplica y falta de autoridad. Nunca conceder por defecto ni restaurar privilegios. Verificar expiración y recuperación ante fallo entre rotación y persistencia.
- Comparar rendimiento de fotografías y efectos del bloqueo sobre navegación. Si se conserva Sanctum, probar tokens sintéticos vigentes, vencidos y revocados sin credenciales reales.

## Seguimiento

Para P01.3-D, unificar el tratamiento de usted. Se propone «Su cuenta ya no tiene acceso al Portal EDMA. Comuníquese con Administración». Conservar respuestas genéricas para visitantes. Sin cambios de textos funcionales en este diagnóstico. No se inició C ni etapas posteriores.
