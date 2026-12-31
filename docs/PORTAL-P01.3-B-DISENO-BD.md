# Portal EDMA · P01.3-B · Diccionario estructural de sesiones

## 30 de diciembre de 2026 · Estructura aplicada

Las tres migraciones se aplicaron primero en `system_edma_testing` y después en `system_edma`, con MySQL 8.0.30 e InnoDB. **La revocación funcional sigue pendiente.** El esquema por sí solo no incrementa versiones, emite vínculos ni invalida sesiones. La decisión vigente sustituye la propuesta inicial de un vínculo único por navegador.

### Diccionario y restricciones

| Migración | Tabla y columna | Tipo, nulabilidad y valor inicial | Restricción o índice |
| --- | --- | --- | --- |
| 2026_12_30_000001_add_version_sesion_to_users_table | users.version_sesion | BIGINT UNSIGNED NOT NULL DEFAULT 1 | ck_users_version_sesion CHECK (version_sesion >= 1) |
| 2026_12_30_000002_add_version_autorizacion_to_roles_table | roles.version_autorizacion | BIGINT UNSIGNED NOT NULL DEFAULT 1 | ck_roles_version_autorizacion CHECK (version_autorizacion >= 1) |
| 2026_12_30_000003_create_vinculos_sesion_table | vinculos_sesion.id | BIGINT UNSIGNED NOT NULL AUTO_INCREMENT | PRIMARY KEY |
| Misma migración | vinculos_sesion.huella_sesion | BINARY(32) NOT NULL, sin valor predeterminado | uq_vs_huella UNIQUE |
| Misma migración | vinculos_sesion.expira_en | DATETIME(6) NOT NULL, sin valor predeterminado | idx_vs_expira INDEX |

Sin índices adicionales de versión. La tabla nueva no lleva timestamps ni claves foráneas. El DDL explícito evita que Laravel 10 genere BLOB. Se conserva la estructura de `role_user`, con su PK autoincremental, pareja única y FK originales. Los modelos User y Rol convierten versiones en enteros y las excluyen de asignación masiva y serialización. VinculoSesion protege la huella y conserva microsegundos.

### Validación

- En pruebas aisladas, EstructuraSeguridadSesionesTest completó tres pruebas y 104 aserciones. Se verificaron tipos, índices, restricciones, valor 1 en altas, rechazo de cero, incremento atómico reversible, binarios de 32 bytes, unicidad, microsegundos y modelos. No se repitieron las pruebas al aplicar en desarrollo.
- En desarrollo se comprobó el respaldo SQL previo mediante recuentos por tabla, finalización del volcado y SHA-256. La verificación no incluyó restauración. El archivo de control privado conserva el inventario y los recuentos iniciales.
- Inventario de desarrollo antes y después, respectivamente, de 83 a 84 tablas, de 88 a 91 migraciones, de 882 a 887 columnas y 157 FK en ambos casos. Las únicas tres pendientes quedaron registradas en el lote 11, sin otras pendientes.
- Coincidieron las 475 filas anteriores de las 83 tablas, comparando las columnas preexistentes y excluyendo del historial solo las tres altas. Los 8 usuarios y 3 roles recibieron versión 1. Ambos CHECK están activos. Se conservan las 9 asignaciones y la definición de role_user. `vinculos_sesion` empezó vacía.

### Reversión y transición

Conservar el respaldo verificado y ensayar su recuperación primero en un entorno desechable. Si se requiere revertir solo código, mantener la ampliación aditiva cuando sea compatible. Una reversión estructural requiere autorización independiente, ventana sin escrituras, copia actualizada y comprobación de dependencias. Los métodos down, en orden 000003, 000002 y 000001, eliminarían la tabla, los CHECK y sus columnas. Son destructivos para esos datos. No se ejecutaron. Una vez activa la revocación, impedir que una restauración de versiones antiguas rehabilite sesiones. Requerir reautenticación y coordinar todos los nodos de Portal y Campus antes de reabrir.

El [plan funcional](PORTAL-P01.3-B.md) mantiene pruebas independientes de concurrencia, rotación y reautenticación. La huella prevista es HMAC-SHA256 por guard, identidad e identificador físico vigente. No se generaron claves.

## Antecedente del 29 de diciembre de 2026 · Propuesta original

El texto histórico siguiente conserva las alternativas que se evaluaron. Prevalecen el diccionario y la decisión del 30 de diciembre.

29 de diciembre de 2026 · Para evaluación independiente. Sin aprobación estructural, DDL, migraciones ni cambios de datos. Véase el [diagnóstico de sesiones](PORTAL-P01.3-B.md).

## Decisión solicitada

Evaluar dos contadores persistentes y un vínculo de sesión de navegador. Son tres problemas con alcances distintos. La cuenta puede estar en varios dispositivos. Un rol puede afectar a muchas cuentas. Un mismo identificador de Laravel puede transportar dos identidades independientes. Ninguna de las tres decisiones depende de que sobreviva una entrada de caché.

### 1. Vigencia institucional

- Proponer `users.version_sesion BIGINT UNSIGNED NOT NULL DEFAULT 1`. Valor positivo, monotónico, sin reinicios ni reutilización. Validación en servicio y CHECK de mínimo 1 si la versión objetivo lo soporta. Sin índice nuevo, se consulta por la PK existente.
- Incremento atómico junto al cambio real de estado, tanto al desactivar como al reactivar, y en cada sustitución de contraseña, incluido el restablecimiento administrativo. No incrementar por último acceso, cambios de perfil, cierre local ni modificación ordinaria de roles. No usar un valor leído y sobrescrito sin bloqueo. No admitir desbordamiento.
- Una sesión del guard conserva el id del usuario y la versión de su login. Una diferencia invalida ese guard en cualquier dispositivo al siguiente control. La actualización voluntaria autorizada puede emitir una nueva marca solo al guard que acaba de acreditar su identidad. Un restablecimiento administrativo nunca emite marcas al destinatario.

### 2. Vigencia por rol y asignación

- Proponer `roles.version_autorizacion BIGINT UNSIGNED NOT NULL DEFAULT 1`, con las mismas reglas de positividad y progresión. Incrementar en la misma transacción que cada activación, desactivación o cambio del significado de un rol. La PK basta para la consulta. No hacer actualizaciones masivas de usuarios al cambiar un rol.
- Reutilizar `role_user.id` BIGINT UNSIGNED autoincremental para distinguir asignaciones. La clave única `uq_role_user(user_id, role_id)` ya protege la pareja. No agregar otra ni modificar las FK existentes. Cada reasignación debe tener un id nuevo. Prohibir reutilizar un id anterior, reasignar la pareja en la misma fila o restaurar la fila antigua como concesión nueva. Una operación idempotente sobre un vínculo vigente conserva su id. Si el futuro modelo reactiva filas en sitio, reevaluar una versión de asignación antes de permitirlo.
- Guardar en la sesión del servidor las tuplas de concesión inicial con id de rol, id de asignación y versión de rol, acotadas al usuario y al guard. Exigir coincidencia con las activas hoy. Una nueva tupla requiere volver a autenticarse. Las demás continúan disponibles. No aumentar la versión general de cuenta por este motivo.

### 3. Protección del identificador anterior frente a escrituras concurrentes

Proponer una tabla mínima `vinculos_sesion` solo si no se acredita una garantía equivalente del almacenamiento de sesiones elegido. Recomendada con el gestor de archivos observado. Una fila por contexto autenticado de navegador, compartida por ambos guards, sin almacenar contraseña, cookie, token CSRF, IP ni identificador de sesión en claro.

| Campo propuesto | Tipo | Restricción y finalidad |
| --- | --- | --- |
| id | BIGINT UNSIGNED | PK autoincremental. Identifica el vínculo en la sesión interna. |
| huella_sesion | BINARY(32) | NOT NULL, UNIQUE. Huella SHA-256 del identificador aleatorio vigente, calculada en el servidor. |
| expira_en | DATETIME(6) | NOT NULL. Límite de vida absoluto bajo política institucional por aprobar. Comparar en una referencia horaria uniforme. Índice simple para mantenimiento por vencimiento si se adopta esa tarea. |

La tabla no necesita FK a una cuenta. Podría haber una cuenta web y otra campus en el mismo contexto. No sustituye el almacén de sesiones de Laravel. La inactividad se mantiene en el gestor de sesión, el límite absoluto no se renueva con cada fotografía. Validar el plazo, zona horaria y retención antes de implementar. Nunca aprobar un acceso si falta el vínculo, ha vencido o su huella no coincide.

- Crear vínculo al primer login verificado. Si ya existe otro guard, validar el vínculo anterior y conservar su identidad válida. En todo cambio de identificador pasar de la huella anterior a la nueva bajo bloqueo o actualización condicional por id, huella anterior y vigencia. Solo una transición puede ganar. Nunca reemplazar a ciegas, recrear un vínculo por una petición antigua ni emitir la cookie de una transición perdedora.
- En salida parcial retirar solo el guard afectado y rotar el vínculo del navegador. En salida total marcar el vínculo vencido. Una petición atrasada que reescriba el archivo anterior tendrá una huella inválida. Un fallo entre la actualización persistente y el guardado de sesión debe denegar el acceso y puede obligar a reingresar. No prometer atomicidad distribuida entre MySQL, archivos y navegador.
- Si la infraestructura ofrece control equivalente que impida escrituras obsoletas y recreación del identificador, presentar evidencia con pruebas de carrera y omitir la tabla. Evitar dos mecanismos persistentes equivalentes.

## Alternativas y costes

Estado vigente y comparación de contraseñas sin cambios de esquema dejan sin detectar transiciones intermedias. `updated_at` cambia por operaciones ordinarias y no identifica por sí solo cada evento. La caché volátil pierde la evidencia al vaciarse. Un almacén externo persistente añade coordinación con MySQL. Un solo contador de usuario es más sencillo, pero expulsaría sesiones multirrol y exigiría propagar cada cambio global. Un registro completo por usuario, dispositivo y guard ofrece revocación selectiva y auditoría a costa de mayor cardinalidad y sincronización. El vínculo propuesto solo resuelve la rotación del navegador. No incorpora gestión remota de dispositivos.

Los contadores requieren controlar todas las escrituras, incluidas importaciones, consultas masivas y cambios administrativos. Preferir servicios transaccionales únicos y restringir escrituras fuera del circuito. Si no se puede garantizar esa condición, someter a Diseño de Base de Datos la alternativa de disparadores centralizados, sin duplicar incrementos en la aplicación. Las escrituras directas que omitan la versión invalidan la garantía.

## Compatibilidad, despliegue propuesto y pruebas

1. Confirmar nombres, motor, versión de MySQL, restricciones positivas, referencia horaria, índices, plazo absoluto y política de mantenimiento. Medir el coste de alterar tablas en un esquema equivalente aislado. La estructura observada en desarrollo y las migraciones coinciden para los campos reutilizados.
2. Tras aprobación independiente, preparar cambios aditivos y su reversión en una base aislada. Valor inicial 1 para filas existentes y tabla nueva vacía. No recrear usuarios, asignaciones ni claves. Sin reescritura de contraseñas. No trasladar operaciones ficticias a producción.
3. Coordinar todos los escritores y lectores de ambos sistemas. Evitar nodos antiguos que acepten sesiones sin marca. En el corte, exigir nuevo ingreso por guard para sesiones heredadas. Ante reversión, bloquear acceso mientras se restaura una política compatible e invalidar sesiones emitidas bajo reglas incompatibles. No restaurar versiones antiguas con sesiones aún válidas.
4. Validar incrementos simultáneos, rollback transaccional, cambios repetidos en un mismo segundo, alta idempotente, retirada y reasignación, rol global, dos navegadores, dos guards, fallo durante rotación, vencimiento y escritura tardía. Probar persistencia ante reinicio y pérdida de caché. Verificar planes de consulta por PK y por el índice de la pareja. Las pruebas de persistencia con confirmación real requieren entorno desechable autorizado.

Este documento queda listo para trasladar a la conversación de Diseño de Base de Datos. No constituye autorización de implementación.
