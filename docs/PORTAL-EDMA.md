# Portal EDMA · Lista maestra y decisiones

## 29 de diciembre de 2026

P00 y P01.1 cerrados por aprobación expresa. Se mantiene el orden de P00, apartado 7.6. La aprobación de la lista no aprueba por sí sola las decisiones abiertas.

| Orden | Bloques |
| --- | --- |
| 1–5 | P00 Diagnóstico, P01 Seguridad, P02 Errores académicos críticos, P03 Componentes, P04 Búsqueda |
| 6–10 | P05 Personas, P09 Usuarios, P06 Empleados, P07 Docentes, P10 Catálogos académicos |
| 11–15 | P08 Estudiantes, P11 Grupos, P12 Solicitudes, P13 Matrículas, P14 Pagos |
| 16–21 | P15 Calificaciones, P16 Experiencia estudiantil, P17 Experiencia docente, P18 Navegación y textos, P19 Módulos complementarios, P20 Regresión y cierre |

Cada bloque debe dejar constancia de alcance, decisiones aprobadas, implementación controlada, pruebas focalizadas, revisión, pendientes y cierre explícito. Los cambios estructurales y cualquier intervención en Campus requieren autorización aparte.

### DEC-P26 · Nivel de ingreso y nivelación

El nivel predeterminado es el primer nivel activo del programa según `orden`. Administración puede asignar uno superior de ese mismo programa tras una prueba de nivelación que lo justifique. Se conserva la trazabilidad de la decisión sin fabricar aprobaciones, notas ni matrículas de niveles previos. DEC-P25 exige seleccionar un programa compatible con el segmento y permite preselección visible si es el único válido. DEC-P24 exige responsable para menores de 18 años.

| Bloque | Hallazgos y trabajo pendiente |
| --- | --- |
| P08 | ERR-16, ERR-17 y ERR-18. El alta manual presupone A0, toma el primer programa del segmento y permite registrar menores sin responsable. FUN-19. Completar el flujo administrativo de prueba de ubicación reutilizando el modelo ExamenUbicacion y su tabla examenes_ubicacion. No se encontró una operación de programación, captura del resultado o decisión trazable del nivel superior. |
| P10 | RIE-04 y RIE-05. Verificar programa, pertenencia, primer nivel activo y orden superior al decidir el ingreso. La nomenclatura de los niveles es libre. |
| P12 | ERR-19. CrearSolicitudInscripcionService y el formulario público dependen de A0. AprobarSolicitudInscripcionService ya usa el primer nivel activo por orden e id. La solicitud ofrece requiere_examen_ubicacion, nivel solicitado, nivel autorizado y examenesUbicacion(). Enlazar el resultado real sin equiparar solicitud, aprobación financiera y matrícula. |
| P13 | FUN-19. La consulta y el registro de matrícula ya usan estudiantes.nivel_autorizado_id. Verificar que una nivelación justificada habilite el nivel correspondiente sin inventar trayectoria previa. P15 conserva independencia de las calificaciones internas del Campus. |

La migración de examenes_ubicacion exige estudiante y combina de manera única estudiante e intento. La solicitud es opcional. Hay campos para fechas, estado, calificación, niveles, evaluador y observaciones. La referencia al evaluador admite nulos. La estructura por sí sola no prueba que se registre la decisión. Estas conclusiones corresponden a inspección de código, sin consultar filas ni cambiar procesos académicos.

### P01.2-A · Archivos privados

Aprobadas DEC-P13 y DEC-P31 a DEC-P40. La fotografía es privada. Se conservan las rutas relativas, los permisos y los discos independientes de Talento y Campus. DEC-P02 mantiene la verificación automática de los documentos de formación incorporados por Administración. Se conserva el usuario inmutable (DEC-P28) y el cambio obligatorio de toda contraseña temporal (DEC-P15).

| Disco | Raíz privada dentro de storage/app | Referencia conservada |
| --- | --- | --- |
| portal_fotografias | private/portal/fotografias | personas.foto_perfil |
| portal_documentos | private/portal/documentos | documentos_persona.ruta_archivo |
| portal_comprobantes | private/portal/comprobantes | comprobantes_pago.ruta_archivo para pagos y solicitudes |

Los archivos nuevos tienen nombres priv- seguidos de un UUID y extensión determinada por contenido. Los enlaces de las vistas usan identificadores y pasan por el Portal. Las fotografías las consultan Administración y el titular con perfil estudiantil o docente autorizado. Los respaldos y comprobantes permanecen restringidos a Administración.

La compatibilidad histórica solo se habilita por defecto en `local`, `development` y `testing`. `PORTAL_LECTURA_HISTORICA=false` la desactiva. En producción y en entornos desconocidos o sin definir queda deshabilitada aunque se solicite activarla. Solo se consulta el disco public si falta el archivo privado y la ruta pertenece al contexto histórico. Un archivo privado inválido o una carga nueva ausente no deben resolverse desde el disco público. La aplicación no redirige al enlace estático. No se han cambiado variables de entorno.

En desarrollo las copias públicas de prueba pueden seguir accesibles por fuera de Laravel. Desactivar la compatibilidad por sí solo no impide ese acceso. Se conservan los archivos existentes.

P01.2-A cerrada por aprobación expresa. FUN-19 sigue con prioridad alta en P08, P12 y P13. Reutilizar la tabla, el modelo, las relaciones y el nivel autorizado que ya consulta Matrículas. Sin implementación académica en P01.

### P01.2-B · Pruebas aisladas

**P12 · ERR-24 · Prioridad alta, resolución obligatoria antes de producción.** La solicitud pública de un adulto sin responsable falla. StoreSolicitudInscripcionPublicaRequest calcula edad_calculada pero no la incluye entre los datos validados que recibe CrearSolicitudInscripcionService. El valor predeterminado de cero activa el flujo de menores y falla la lectura de responsable_pais_residencia_id. Se comprobó la compensación del comprobante nuevo. El caso de menor con responsable pasó. Conservar la prueba fallida y corregir el flujo en P12 previa autorización.

**Aislamiento.** Laravel en testing, configuración sin caché, MySQL local system_edma_testing, edma_testing@127.0.0.1, FK activas y acceso a system_edma denegado con 1142. Discos simulados, transacciones exteriores revertidas y datos ficticios.

**Cobertura.** Los siete casos iniciales pasaron con 225 aserciones. La ampliación detectó que se aceptaba un PDF truncado. ArchivoPortal comprueba ahora también startxref, el rango del desplazamiento y el cierre %%EOF. Es una comprobación básica de formato. La edición intercalada y las interrupciones de pago simulan concurrencia y confirmación lógica dentro de la transacción de prueba. Quedan fuera el bloqueo entre procesos y una confirmación física persistente.

**Resultado final por suite, sin sumar repeticiones.** Portal 16 de 17, 645 aserciones y un fallo ERR-24. CampusAutenticacionIndependienteTest y BolsaTalentoTest 17 de 17, 628 aserciones. Total 33 de 34 y 1273 aserciones. Regresión acotada a esas suites.

**Presentación.** Chrome reprodujo en memoria 20 respuestas de Laravel con datos ficticios a 1366 y 390 px. Sin desbordamiento horizontal de página. Se verificaron imágenes y previsualizaciones de los cuatro módulos, enlaces de Formación, carga del PNG, visor PDF e impresión a PDF de matrícula e historial. Las imágenes de un píxel y el PDF vacío de una página permiten verificar la carga. La entrega autorizada se probó por separado en Laravel.

**Seguimiento.** En desarrollo pueden quedar fotos sustituidas, huérfanos, faltantes y rutas antiguas. Sin eliminación automática. Medir listados representativos antes del despliegue. En PHPUnit, 15 GET secuenciales de PNG mínimos generaron 47 consultas en 114 ms en la ejecución completa. No estima latencia de red ni carga concurrente.

**Verificación manual pendiente en entorno aislado.** Usar datos ficticios y discos simulados con el mismo control de identidad y reversión. Abrir los cuatro módulos como Administración a 1366 y 390 px. Elegir una persona o empleado al crear, cambiar la foto en Personas y revisar recorte, campos y controles. En Formación abrir y descargar el mismo PDF y cotejar su contenido. En Pagos revisar un recibo multipágina y otro en imagen con zoom. Como estudiante revisar los saltos de página de matrícula e historial desde la vista de impresión. Comprobar también la URL estática contra un servidor de pruebas y confirmar que no entrega bytes del archivo nuevo. No usar el servidor de desarrollo.

P01.2-B cerrada técnicamente por aprobación expresa con las observaciones documentadas. Se conserva la prueba fallida de ERR-24.

### P01.2-C · Preparación del almacenamiento para producción

La aclaración aprobada sustituye el traslado histórico previsto en las decisiones de almacenamiento. Todos los registros operativos y archivos existentes de desarrollo son ficticios y pueden seguir utilizándose en desarrollo. Los datos reales comenzarán después de la publicación oficial. No aplican migración histórica, herramientas de traslado ni conciliación exhaustiva. No se autoriza borrar ni mover los datos de prueba.

Se verificaron diez combinaciones en memoria de entorno y opción de lectura en `config/filesystems.php`, sin cambios en archivos de entorno. La configuración declara un enlace de almacenamiento público únicamente hacia `storage/app/public`.

#### Lista previa a la publicación

- [ ] Partir de una base sin operaciones ficticias. Conservar catálogos, configuración y datos iniciales institucionales necesarios.
- [ ] Excluir archivos de prueba, cargas antiguas y cachés de desarrollo. Conservar los recursos gráficos institucionales legítimamente públicos.
- [ ] Resolver ERR-24 y repetir su prueba sin rebajar las comprobaciones.
- [ ] En el servidor, confirmar `APP_ENV=production`, regenerar allí la caché de configuración si se usa y comprobar el valor efectivo `filesystems.portal_lectura_historica=false`.
- [ ] Verificar que el servidor entrega exclusivamente desde `public/` y que ningún alias, enlace, ruta estática o regla del servidor publica directorios privados.
- [ ] Verificar permisos del proceso de aplicación y escritura de documentos, fotografías y comprobantes exclusivamente en sus tres discos privados.
- [ ] En servidor web aislado equivalente, comprobar con muestras ficticias que las rutas estáticas no sirven contenido privado, que la entrega autenticada respeta la pertenencia y que previsualización, descarga e impresión funcionan. Repetir las comprobaciones manuales de B y medir listados representativos.

P01.2-C se cierra en su alcance documental y de configuración. Las verificaciones sobre infraestructura permanecen pendientes del futuro despliegue.

### P01.3 · Autorización y sesiones

Revisión estática y diseño. Pendiente de autorización para implementar y ejecutar pruebas. Se inspeccionaron modelos, migraciones, controladores, solicitudes, vistas, middleware, configuración, pruebas existentes y el registro en memoria de rutas de `routes/web.php`. No se iniciaron sesiones ni se consultaron cuentas. Las consecuencias descritas se deducen del código y quedan por reproducir con datos ficticios.

#### Mapa de acceso

El grupo web incorpora sesión, cookies y CSRF. El Portal exige `auth` (guard predeterminado `web`), `credential.current:web` y `password.change.required` en sus 130 rutas. Fuera del prefijo hay dos rutas de login para invitados y tres autenticadas con verificación de credencial para cambio de contraseña y salida. El acceso directo por URL atraviesa los mismos filtros que la navegación.

| Área | Rutas | Control actual y alcance |
| --- | ---: | --- |
| Administración | 111 | Rol Administrador, incluidas gestión de usuarios, expedientes, pagos, calificaciones y cinco rutas de Bolsa con el permiso adicional gestionar-talento. |
| Estudiantes | 10 | Rol Estudiante. Consultas como matrícula y pagos se vinculan al perfil de la persona autenticada. |
| Docentes | 7 | Rol Docente. MisGruposDocenteController verifica relación personal y asignación del grupo. Conservar los controles por recurso para notas y grupos. |
| Comunes | 2 | Inicio resuelve Administrador, Estudiante y Docente en ese orden. Fotografía verifica cuenta y rol activos, titularidad y perfil o permiso administrativo. |

El esquema utiliza `users.activo`, `roles.activo` y la asignación única por pareja en `role_user`. La autorización general se basa en roles. Un rol no acredita por sí mismo la pertenencia a un expediente, pago o grupo.

#### Hallazgos y propuestas pendientes

1. **Alta · Cuenta desactivada.** LoginController normaliza el código, exige cuenta activa y regenera la sesión. UsuarioController::cambiarEstado impide la autodesactivación y cambia el indicador, sin revocar sesiones. VerificarCredencialVigente refresca el usuario y verifica la contraseña, pero no su estado. Una sesión abierta puede conservar acceso incluso al cambio de contraseña. Propuesta para el Portal: validar la cuenta en toda solicitud web autenticada del Portal, también fuera del prefijo. Terminar únicamente la autenticación web si deja de estar activa. Mantener salida operativa y respuestas coherentes para HTML y JSON.
2. **Alta · Roles efectivos.** LoginController no exige un rol habilitado. VerificarRol, InicioPortalController, varios controladores y Form Requests de pagos, matrícula y calificaciones usan `tieneRol`, que solo consulta asignación. Desactivar el rol conservando la relación no retira ese permiso. Quitar la relación sí afecta a la siguiente consulta, y añadirla puede otorgar acceso a una sesión abierta. Documentos, comprobantes, fotografías, administración de aulas y el permiso de Bolsa ya aplican verificaciones más estrictas. Propuesta: reutilizar `tieneRolActivo`, comprobar los tres roles admitidos al entrar y antes de cada acción, y centralizar la decisión del Portal sin redefinir `tieneRol` globalmente. Conservar los controles de titularidad. Denegar con 403 el área no autorizada. Si no queda ningún rol válido, cerrar solo web y evitar bucles en login. Mantener los demás roles válidos al retirar uno y exigir nueva autenticación para elevaciones.
3. **Alta · Revocación y sesión anterior.** Los dos logins guardan por separado `password_hash_web` y `password_hash_campus`. Ante cambio o restablecimiento, el middleware compartido compara con el valor actualizado y cierra el guard obsoleto en su próxima petición. Si falta la marca la inicializa con el valor actual, por lo que no puede demostrar vigencia previa. LoginController::destroy usa `regenerate()` con destrucción anterior desactivada por defecto en la versión instalada. La permanencia del identificador anterior depende del controlador de sesión. Propuesta: en Portal rechazar sesiones sin evidencia de login antes de que se inicialice la marca, rotar destruyendo la sesión anterior y conservar los datos necesarios del otro guard. Comprobar peticiones simultáneas. Evitar vaciar toda la sesión. No cambiar el middleware compartido sin revisión independiente.
4. **Alta · Cambio de contraseña.** El restablecimiento administrativo cambia la contraseña y reactiva `debe_cambiar_password`. El formulario web está disponible también fuera del cambio obligatorio, no pide contraseña actual para un cambio voluntario y muestra un mensaje de contraseña temporal. CambiarPasswordController usa `withInput()` al rechazar la contraseña repetida, lo que puede guardar claves y confirmación como entrada temporal en sesión. No rota explícitamente el identificador al finalizar. Propuesta: separar los dos casos, exigir confirmación de identidad para el voluntario, excluir secretos de la entrada recuperable y rotar la sesión conservando solo la autenticación vigente. Mantener el cambio obligatorio y la actualización de la marca del guard que hizo el cambio.
5. **Media · Navegación.** El menú lateral usa asignaciones y la barra superior enumera roles sin filtrar. En `components/portal/navbar.blade.php`, «Mi perfil» se calcula por relaciones personales y enlaza a expedientes administrativos, posible 403 para cuentas sin Administrador. Usar los mismos permisos efectivos en inicio y vistas. Dirigir a `portal.mi-perfil.index` o `portal.docente.mi-perfil.index` según área activa. Reservar enlaces administrativos a autorizados y preservar la prioridad del inicio para cuentas con varios roles.
6. **Preventiva · Ingreso.** No se identificó limitador específico en POST de login del Portal ni en su controlador. Proponer limitación de intentos con las herramientas de Laravel, mensajes genéricos y recuperación tras la ventana de espera. No modificar el login de Campus.

#### Dependencias y límites

Los guards `web` y `campus` mantienen identidades y destinos separados (`url.intended` y `campus.url.intended`). Comparten proveedor de usuarios, contraseña, obligación de cambio, modelo User, relaciones, sesión Laravel, token CSRF y VerificarCredencialVigente. El cierre de uno debe preservar el otro, incluso con cuentas diferentes. Para la misma cuenta, el cambio de clave debe invalidar la credencial antigua en ambos. Reutilizar el patrón de VerificarRolCampus y las consultas activas existentes sin invocar un guard equivocado. Mantener intactos Campus, Bolsa y los permisos documentales.

Una comprobación por petición no detecta una desactivación seguida de reactivación entre dos peticiones. Para impedir que revivan sesiones previas, proponer un marcador de revocación por usuario actualizado al cambiar su estado y comparar el conjunto de roles para detectar elevaciones. Evaluar persistencia, disponibilidad y alcance antes de elegir almacenamiento. No se autoriza cambio estructural. Cualquier modificación compartida requiere presentar su impacto antes de intervenir.

#### Plan focalizado propuesto

- Revalidar MySQL aislado, privilegios, denegación sobre desarrollo, discos simulados y reversión. Usar clientes independientes, cuentas ficticias y solicitudes reales de inicio de sesión para las pruebas de ciclo de vida.
- Probar cuenta activa e inactiva, sin rol, rol inactivo, perfiles faltantes y multirrol. Contrastar login, inicio, menús, enlaces, límites de intentos y destinos previstos.
- Contrastar acceso directo HTML y JSON, lectura y escritura por área. Verificar ausencia de cambios ante denegación y pertenencia de fotos, documentos, pagos, grupos y notas.
- Desactivar y reactivar con sesiones abiertas, retirar y añadir roles, desactivar el rol global y repetir con un segundo rol válido. Verificar el siguiente acceso y la exigencia de nueva autenticación al elevar privilegios.
- Comprobar marca ausente, contraseña temporal, voluntaria y restablecida, rotación del identificador, ausencia de claves en entradas recuperables y rechazo de la sesión previa en dos clientes.
- Probar simultáneamente Portal y Campus con igual y distinta identidad, salida en ambas direcciones, continuidad del otro guard, CSRF y pestañas abiertas. Repetir CampusAutenticacionIndependienteTest, BolsaTalentoTest y PortalArchivosPrivadosTest manteniendo ERR-24 visible.

### P01.3-A · Cuentas activas, roles efectivos y acceso al Portal

P01.2-C y el diagnóstico P01.3 quedan aprobados. La división A–F se mantiene en orden. El diagnóstico anterior describe la situación previa. P01.3-A cerrado por aprobación expresa, con sus observaciones y riesgos residuales.

#### Decisiones aprobadas para implementación progresiva

| Bloque | Decisiones y seguimiento |
| --- | --- |
| A · H01–H03 | Una cuenta desactivada pierde el acceso institucional. Ningún rol inactivo concede permisos. Sin roles habilitados no se inicia sesión. Retirar un rol quita sus permisos, conservar otros mantiene el acceso válido y perder el último termina la autenticación del Portal. Las dos identidades siguen siendo independientes. Una cuenta institucional desactivada debe perder acceso en ambos sistemas sin desconectar otras cuentas del navegador. |
| B · Sesiones y cambios de permisos | Exigir nuevo ingreso tras reactivación o elevación de privilegios. Evaluar revocación persistente, desactivación y reactivación entre peticiones, sesiones sin marca vigente, rotación y destrucción de identificadores anteriores. Si requiere cambios estructurales, presentar alternativas, justificación e impacto para autorización independiente antes de intervenir. |
| C · Contraseñas | Exigir contraseña actual en cambio voluntario, preservar el cambio obligatorio de clave temporal e impedir que datos de formulario conserven contraseñas. |
| D · Coherencia | Alinear navegación, controladores y Form Requests con los roles efectivos. Corregir «Mi perfil» sin ampliar permisos. |
| E · Ingreso | Limitar intentos de autenticación. |
| F · Regresión | Validar integralmente los bloques aprobados y preservar el seguimiento de ERR-24 en P12 y FUN-19. |

#### Funcionamiento de A

El ingreso web conserva el código EDMA normalizado, la contraseña compartida y el requisito de cuenta activa. `attemptWhen` comprueba un rol válido antes de establecer la sesión. Las credenciales incorrectas, cuentas inactivas y cuentas sin rol habilitado reciben el mismo mensaje genérico. Se respeta el destino solicitado, sujeto a autorización. El inicio general selecciona Administrador, Estudiante y Docente en ese orden, exclusivamente activos.

Después de `auth` y `credential.current:web`, VerificarAccesoPortal usa la cuenta actualizada y AccesoPortal consulta las asignaciones con `tieneRolActivo()`. Sin acceso, cierra solo web, retira la marca de contraseña y el destino web, regenera la sesión y devuelve redirección al login con mensaje o JSON 401. El guard Campus mantiene su propia identidad y verifica su cuenta en su siguiente petición. VerificarRol devuelve 403 para un área no permitida si queda otro rol habilitado. Se mantienen las verificaciones documentales y de pertenencia.

Cobertura de 130 rutas bajo `/portal` (111 administrativas incluidas cinco de Bolsa, diez de Estudiante, siete de Docente, inicio y fotografía), más las tres autenticadas de cambio de contraseña y salida. Estas tres quedan exentas solo del filtro de cambio obligatorio. Los dos accesos al login siguen como invitado. No se detectaron rutas web alternativas hacia funciones protegidas del Portal. `GET /api/user` usa Sanctum fuera del grupo web y devuelve la identidad de API. Sus tokens y ciclo de revocación no se han probado ni modificado en A.

#### Pruebas focalizadas y límites

Se verificaron identidad, permisos, denegación 1142 sobre desarrollo, transacciones, discos simulados y configuración de testing con MySQL local exclusivo. PortalAccesoTest pasó 13 de 13 con 550 aserciones. CampusAutenticacionIndependienteTest pasó 6 de 6 con 265. PortalArchivosPrivadosTest pasó 16 de 17 con 654. Total 35 de 36 y 1469 aserciones. Solo falla ERR-24 en CrearSolicitudInscripcionService, línea 555. Su prueba se conserva. Se actualizó la expectativa de fotografías al cierre de sesión y se añadió rechazo de descarga documental tras desactivar la cuenta.

Se comprobó el inventario de middleware de las rutas y una selección de peticiones HTML y JSON. La sesión de otra cuenta de Campus continuó disponible. Para una cuenta común desactivada, ambos guards rechazaron la siguiente petición respectiva. La verificación opera por solicitud, sin revocación persistente ni cambios en los componentes compartidos. La coherencia visual y las comprobaciones internas redundantes siguen pendientes del bloque D.

### P01.3-B · Sesiones, revocación y cambios de permisos

#### 30 de diciembre de 2026 · Esquema aplicado, funcionalidad pendiente

- [x] Estructura aprobada y validada en testing con tres pruebas y 104 aserciones. Aplicada en system_edma con respaldo previo y lote 11. Inventario final de 84 tablas, 91 migraciones, 887 columnas y 157 FK, sin pendientes. Se conservaron las 475 filas previas, incluidas las nueve asignaciones. [Diccionario y reversión](PORTAL-P01.3-B-DISENO-BD.md).
- [ ] Implementar la revocación funcional en una transición coordinada de Portal y Campus. Un vínculo por guard autenticado. [Reglas y plan](PORTAL-P01.3-B.md).
- [ ] Validar por separado concurrencia, rotación, reautenticación y regresión de ambos sistemas antes de cerrar B.

#### Antecedentes del 29 de diciembre de 2026

Diagnóstico y diseño completados. Implementación pendiente de autorización. Se conservaron las decisiones de independencia de guards, revocación institucional, reautenticación y mantenimiento de permisos restantes. Sin pruebas con escritura ni cambios funcionales.

- [Diagnóstico, alternativas, componentes compartidos, rendimiento y plan de pruebas](PORTAL-P01.3-B.md). Propuesta de limitar cada guard a las asignaciones vigentes que ya poseía al identificarse. Tratar marcas ausentes como autenticación no demostrada. Proteger la rotación frente a respuestas tardías y conservar el otro guard legítimo.
- [Evaluación estructural original](PORTAL-P01.3-B-DISENO-BD.md). Se estudiaron las versiones por cuenta y rol, role_user.id y la necesidad del vínculo persistente. La decisión del 30 de diciembre resuelve esta evaluación.
- Sanctum permanece intacto. No se identificó dependencia interna de GET /api/user, emisión explícita ni tokens en desarrollo. Confirmar consumidores externos antes de decidir su retirada o protección.
- P01.3-D debe revisar el tratamiento formal de usted en mensajes de acceso y conservar la respuesta genérica de autenticación. Se propone «Su cuenta ya no tiene acceso al Portal EDMA. Comuníquese con Administración».
- Continúan pendientes la aprobación del diseño, la evaluación independiente de base de datos, la autorización de los componentes compartidos y las pruebas aisladas y de infraestructura. No se inició P01.3-C ni fases posteriores.
