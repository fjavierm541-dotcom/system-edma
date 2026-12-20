# Base visual y navegación de Campus EDMA

**Estado:** implementada para revisión visual el 20-12-2026. No habilita módulos académicos.

## Alcance

La primera interfaz funcional establece un entorno visual independiente de EDMA Portal mediante `layouts.campus` y componentes Blade propios. Comparte el proveedor `users`, las credenciales y los roles, pero utiliza el guard de sesión `campus`, independiente del guard `web` del Portal. También reutiliza el logo institucional, Bootstrap 5 y Bootstrap Icons del proyecto.

El layout incluye barra superior, menú lateral responsivo, menú del usuario, área principal provisional, alertas y pie. Las cuatro opciones aprobadas son Inicio, Mis aulas, Asignaciones y Calendario. Todas muestran explícitamente contenido provisional y no consultan aulas, matrículas, asignaciones, calendario ni archivos.

## Rutas y acceso

| Método | Ruta | Nombre | Acceso |
|---|---|---|---|
| GET | `/campus-edma/login` | `campus.login` | Invitado del Campus |
| POST | `/campus-edma/login` | `campus.login.store` | Invitado del Campus |
| GET | `/campus-edma` | `campus.inicio` | Docente o Estudiante |
| GET | `/campus-edma/mis-aulas` | `campus.aulas` | Docente o Estudiante |
| GET | `/campus-edma/asignaciones` | `campus.asignaciones` | Docente o Estudiante |
| GET | `/campus-edma/calendario` | `campus.calendario` | Docente o Estudiante |
| GET | `/campus-edma/perfil` | `campus.perfil` | Docente o Estudiante |
| GET | `/campus-edma/cambiar-password` | `campus.password.edit` | Docente o Estudiante |
| PUT | `/campus-edma/cambiar-password` | `campus.password.update` | Docente o Estudiante |
| POST | `/campus-edma/logout` | `campus.logout` | Docente o Estudiante |

Las rutas protegidas requieren `campus.auth`, `campus.rol:Docente,Estudiante` y, salvo cambio de contraseña/logout, `campus.password.change.required`. Se conserva `/campus` como página pública institucional; por esa colisión preexistente el entorno autenticado usa `/campus-edma`.

## Autenticación y aislamiento

- `campus` y `web` son guards de sesión distintos sobre el mismo proveedor Eloquent `users`; no se duplican usuarios ni contraseñas.
- Cada guard almacena su propio identificador autenticado, por lo que el navegador puede mantener cuentas distintas en Portal y Campus.
- El Campus conserva su destino pendiente en `campus.url.intended`; no utiliza la clave de redirección pendiente del Portal.
- Login Campus exige usuario activo y rol Docente o Estudiante. Credenciales incorrectas, usuarios inactivos y cuentas sin rol autorizado no crean una sesión Campus.
- El logout de cada entorno cierra únicamente su guard, regenera el identificador de sesión y el token CSRF, y preserva el otro guard.
- El cambio obligatorio de contraseña usa controlador, vista y rutas Campus, sin redirecciones automáticas al Portal.
- El perfil del Campus usa el usuario del guard `campus`. El acceso a EDMA Portal es un enlace explícito y no transfiere autenticación.
- Los errores 403 y 404 dentro de `/campus-edma` presentan navegación contextual del Campus y conservan su código HTTP.
- La contraseña y `users.debe_cambiar_password` son únicos y compartidos. Cambiar la contraseña desde cualquiera de los dos entornos establece ese campo en `false`; un restablecimiento administrativo actualiza la misma contraseña y lo establece nuevamente en `true`.
- Cada guard conserva en sesión el hash con el que se autenticó. Si la contraseña cambia o se restablece, una sesión previa cierra únicamente ese guard en su siguiente solicitud y exige autenticarse con la credencial vigente; no se elimina la autenticación independiente del otro guard.

## Comportamiento responsivo y accesibilidad

- Escritorio: menú expandible/contraíble con preferencia conservada en almacenamiento local.
- Tableta: menú lateral compacto.
- Celular: panel superpuesto, fondo de cierre y soporte de tecla Escape.
- Incluye enlace para saltar al contenido, foco identificable por controles nativos, `aria-current`, etiquetas accesibles y respeto a `prefers-reduced-motion`.
- El espacio de notificaciones es solo un indicador no interactivo marcado como “próximamente”.

## Campo Código EDMA

Los logins de Portal y Campus utilizan el módulo compartido `resources/js/auth/codigo-edma.js`. El campo conserva el prefijo visual fijo `EDMA-`, convierte letras a mayúsculas, inserta los guiones institucionales y limita la parte editable a 13 caracteres. El módulo admite los formatos de Estudiante, Docente y Empleado ya existentes, incluido el pegado de códigos completos. `NormalizarCodigoEdmaService` continúa siendo la validación y normalización definitiva en el servidor.

## Pendientes

- Aplicar políticas de autorización contextual al implementar cada aula y módulo.
- Resolver H04 antes de consultas históricas con registros eliminados lógicamente.
- Resolver H05 antes de exponer metadatos o descargas de archivos privados.
- Integrar los accesos Portal/Campus de la web institucional en la etapa expresamente autorizada.
