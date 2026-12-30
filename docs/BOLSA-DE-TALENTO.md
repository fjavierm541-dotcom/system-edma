# Bolsa de Talento EDMA

El 28 de diciembre de 2026 se aprobó y aplicó la ampliación estructural para la web institucional de Edumerican Academy Honduras. La migración [2026_12_28_000001_create_postulaciones_laborales_table](../database/migrations/2026_12_28_000001_create_postulaciones_laborales_table.php) incorpora una tabla independiente del Campus.

## Diccionario de `postulaciones_laborales`

MySQL 8.0.30, InnoDB, utf8mb4 y colación `utf8mb4_unicode_ci`. Los campos opcionales admiten NULL y tienen NULL como valor predeterminado. Los obligatorios carecen de valor predeterminado salvo el estado. El identificador se genera automáticamente.

| Campo | Tipo MySQL | Obligatorio | Uso |
|---|---|---|---|
| id | BIGINT UNSIGNED | Sí | Clave primaria autoincremental |
| nombres | VARCHAR(100) | Sí | Nombres del postulante |
| apellidos | VARCHAR(100) | Sí | Apellidos del postulante |
| pais_nacionalidad_id | BIGINT UNSIGNED | Sí | País de nacionalidad |
| tipo_documento | VARCHAR(30) | Sí | Tipo de identificación |
| numero_documento | VARCHAR(50) | Sí | Identificador textual con ceros iniciales |
| correo_electronico | VARCHAR(150) | Sí | Correo de contacto |
| telefono | VARCHAR(30) | Sí | Teléfono de contacto |
| area_interes | VARCHAR(150) | No | Texto libre |
| cv_disco | VARCHAR(50) | Sí | Disco privado |
| cv_ruta_archivo | VARCHAR(500) | Sí | Ruta dentro del disco |
| cv_nombre_original | VARCHAR(255) | Sí | Nombre del archivo recibido |
| cv_mime_type | VARCHAR(100) | Sí | Tipo MIME |
| cv_tamano_bytes | BIGINT UNSIGNED | Sí | Tamaño en bytes |
| consentimiento_aceptado | BOOLEAN (TINYINT(1)) | Sí | Aceptación expresa |
| consentimiento_aceptado_at | DATETIME | Sí | Momento de aceptación |
| version_consentimiento | VARCHAR(30) | Sí | Versión del texto aceptado |
| estado | VARCHAR(20) | Sí | Valor inicial `recibido` |
| observaciones_administracion | TEXT | No | Notas internas |
| revisada_por | BIGINT UNSIGNED | No | Usuario revisor |
| revisada_at | TIMESTAMP | No | Momento de revisión |
| created_at | TIMESTAMP | No | Creación |
| updated_at | TIMESTAMP | No | Última modificación |

## Relaciones y protección del modelo

| Clave | Referencia | Al eliminar / actualizar | Relación de PostulacionLaboral | Inversa |
|---|---|---|---|---|
| fk_pl_pais | pais_nacionalidad_id → paises.id | RESTRICT / CASCADE | paisNacionalidad() | Pais::postulacionesLaborales() |
| fk_pl_revisor | revisada_por → users.id | NO ACTION / NO ACTION | revisadaPor() | User::postulacionesLaboralesRevisadas() |

La clave del revisor omite las acciones referenciales explícitas para mantener la compatibilidad con `ck_pl_revision`. Ambas relaciones son de pertenencia y sus inversas son de uno a muchos.

[PostulacionLaboral](../app/Models/PostulacionLaboral.php) admite asignación masiva de los ocho campos comprendidos entre `nombres` y `area_interes`. Convierte a enteros las claves externas y el tamaño, a booleano el consentimiento y a fechas los momentos de aceptación y revisión. La serialización predeterminada oculta el número de documento, los datos de contacto, los cinco campos del CV, el consentimiento y sus metadatos, las observaciones y los datos y la relación del revisor.

## Unicidad e índices

| Nombre | Clase | Columnas en orden |
|---|---|---|
| uq_pl_documento | Único | pais_nacionalidad_id, tipo_documento, numero_documento |
| uq_pl_cv | Único | cv_disco, cv_ruta_archivo |
| ix_pl_estado_fecha | Secundario | estado, created_at |
| ix_pl_nombre | Secundario | apellidos, nombres |
| ix_pl_correo | Secundario | correo_electronico |
| ix_pl_revisor | Secundario | revisada_por |

El primer índice único también sirve a la clave foránea del país. El correo admite repeticiones.

## Restricciones CHECK activas

| Nombre | Condición |
|---|---|
| ck_pl_documento | Tipo exacto `dni` o `pasaporte` |
| ck_pl_estado | Estado exacto `recibido`, `en_revision`, `de_interes` o `archivado` |
| ck_pl_consentimiento | consentimiento_aceptado = 1 |
| ck_pl_mime | MIME exacto `application/pdf` |
| ck_pl_tamano | De 1 a 5 242 880 bytes, ambos incluidos |
| ck_pl_revision | Revisor y fecha de revisión ambos NULL o ambos informados |

Las tres comparaciones textuales usan conversión binaria para exigir los literales exactos.

## Reglas funcionales aprobadas

- El formulario público permitirá postularse sin autenticación y dejar vacía el área de interés.
- Antes de comprobar duplicados, el servidor normalizará el documento como texto conservando ceros iniciales y caracteres significativos. La combinación de país, tipo y número será única incluso ante envíos simultáneos. El formulario nunca sobrescribirá una postulación ni revelará si el documento ya existe.
- Se exigirá consentimiento y un CV en PDF de hasta 5 MiB. El servidor validará el tamaño, el MIME real y el contenido del PDF. Los CHECK solo verifican los metadatos almacenados.
- El CV se almacenará en una ubicación privada independiente de los archivos del Campus. Solo usuarios con rol Administrador podrán consultar, descargar y gestionar postulaciones. Administración verificará las solicitudes antes de actualizar datos.
- La postulación no creará automáticamente personas, empleados, docentes ni usuarios. Quedan fuera del alcance la gestión de vacantes y la contratación automatizada.

## Implementación funcional del 28 de diciembre de 2026

Los enlaces «Postularme» y «Compartir mi perfil» de Empleos abren el mismo formulario. La vista usa el diseño de EDMA Web, conserva los valores tras errores, pide volver a seleccionar el PDF y desactiva el botón durante el envío. La confirmación usa un aviso temporal de sesión sin información personal y enlaza a Empleos.

| Método | Ruta | Nombre Laravel | Acceso y operación |
|---|---|---|---|
| GET | /empleos/postularme | website.talento.create | Público, formulario y países activos |
| POST | /empleos/postularme | website.talento.store | Público, validación y registro |
| GET | /empleos/postularme/confirmacion | website.talento.confirmacion | Tras el envío. Sin aviso de sesión vuelve a Empleos |
| GET | /portal/bolsa-de-talento | portal.talento.index | Administración, listado |
| GET | /portal/bolsa-de-talento/{id} | portal.talento.show | Administración, detalle |
| PATCH | /portal/bolsa-de-talento/{id} | portal.talento.update | Administración, estado y observaciones |
| GET | /portal/bolsa-de-talento/{id}/cv | portal.talento.ver | Administración, vista en el navegador |
| GET | /portal/bolsa-de-talento/{id}/cv/descargar | portal.talento.descargar | Administración, descarga |

### Recepción, privacidad y duplicados

- El grupo web protege los cambios con CSRF. El límite de recepción es de cinco intentos por minuto por IP. El sexto devuelve HTTP 429 con un aviso en español.
- `PostulacionRequest` valida los campos del diccionario. El documento se convierte a mayúsculas y se eliminan espacios. Se conservan ceros iniciales, letras, dígitos, guiones, puntos y barras. El servidor registra la aceptación, la fecha y la versión `2026-12-28`.
- El selector telefónico inicia en Honduras (+504). Usa las regiones y ejemplos de libphonenumber, los nombres en español de PHP Intl y banderas locales de flag-icons. La nacionalidad sugiere una región por código ISO hasta la primera selección manual. La región permite distinguir países con prefijo compartido. El formulario conserva la elección y el número local tras errores. El servidor comprueba el plan nacional y guarda solo el teléfono E.164, con signo + y hasta 15 dígitos.
- El formulario muestra el nombre y tamaño del PDF y permite reemplazarlo. Tras un error del servidor se solicita volver a seleccionarlo. Los mensajes distinguen ausencia, tipo, extensión, tamaño, transferencia incompleta y estructura dañada. Los comentarios válidos en las referencias y los diccionarios PDF se interpretan sin cambiar los desplazamientos de los datos originales.
- El servidor comprueba extensión, MIME, tamaño, cabecera PDF, objetos, referencias y marca final. Esta comprobación estructural no incluye análisis antivirus. Los archivos se guardan con UUID y extensión PDF en el disco local privado `talento`, bajo `storage/app/private/talento`, fuera de la raíz pública y del Campus.
- La inserción ocurre dentro de una transacción antes de escribir el PDF. El índice `uq_pl_documento` impide duplicados concurrentes. Ante esa colisión se devuelve la misma confirmación y se conservan íntegros el perfil y el CV originales. Si falla la escritura se revierte el registro y se elimina el archivo parcial.

### Consulta y revisión

Recursos Humanos muestra «Bolsa de talento» con el permiso `gestionar-talento`. El servidor exige sesión web del Portal, credencial vigente, cambio de contraseña completado, usuario activo y rol Administrador activo. Las cinco rutas aplican el permiso antes de consultar el perfil. Las respuestas de CV se sirven desde el disco autorizado con nombre de salida controlado, MIME PDF, `nosniff` y caché privada sin almacenamiento.

El listado muestra 15 perfiles por página, los más recientes primero. Permite buscar por nombre completo, correo o documento y combinar filtros de estado, país, área y día de recepción. El detalle muestra el archivo y la última revisión. Tras confirmar en el modal se guardan el estado, las observaciones internas (hasta 16 000 caracteres), el usuario autenticado y la fecha del servidor. Se conserva la configuración horaria `America/Tegucigalpa`. El esquema registra únicamente la última revisión.

## Validación estructural del 28 de diciembre de 2026

En `system_edma_testing` se validaron previamente la estructura, los valores admitidos, los rechazos, las relaciones y la privacidad con 2 pruebas y 77 aserciones. Los datos ficticios se revirtieron. Estas pruebas no se repitieron en desarrollo.

En `system_edma` se confirmó la conexión local y una única migración pendiente. Antes de ejecutar `php artisan migrate` se verificó la finalización del respaldo, la presencia de las 82 tablas y de datos para cada tabla con registros. El respaldo privado está en `storage/app/backups/system_edma-antes-bolsa-20261228.sql`. El archivo JSON del mismo nombre guarda las huellas SHA-256 del respaldo y la migración y los recuentos por tabla antes y después.

La migración quedó registrada en el lote 10. El [inventario general](../PROJECT_CONTEXT.md#inventario-general) recoge los totales. Se verificaron las 23 columnas, 2 claves foráneas, 2 restricciones únicas, 4 índices secundarios y 6 CHECK activos. Las 81 tablas de datos conservaron sus recuentos. Solo `migrations` aumentó en una fila y la tabla nueva quedó vacía. No quedaron migraciones pendientes.

## Validación funcional del 28 de diciembre de 2026

- `php vendor/bin/phpunit --do-not-cache-result tests/Feature/BolsaTalentoTest.php` completó 8 pruebas y 270 aserciones con MySQL 8.0.30. Se verificaron la cuenta `edma_testing`, el aislamiento de `system_edma_testing`, la denegación de acceso a desarrollo, las FK activas y la configuración de pruebas antes de escribir. Se usaron transacciones reversibles y un disco simulado. Al terminar quedaron cero postulaciones, usuarios y países de prueba.
- Se comprobaron ambas entradas desde Empleos, los campos obligatorios, el consentimiento, DNI y pasaporte extranjero, el área opcional, el límite exacto de 5 MiB, archivos inválidos y excesivos, duplicados, confirmación, límite de solicitudes y limpieza ante fallo de escritura. Se verificaron autorización y denegaciones de acceso, vista y descarga, búsquedas, filtros, paginación, estados y observaciones.
- La revisión de regresiones cubrió Inicio, Empleos, Nosotros, Cursos, Inscripciones y Contacto. Chrome sin interfaz cargó las tres fotos del Hero y comprobó el avance automático, la pausa y el avance manual. El formulario no presentó desbordamiento horizontal en los dos anchos comprobados. Queda pendiente la revisión visual manual del Portal y de dispositivos físicos.
- `npm run build` compiló 124 módulos. Vite dejó para resolución en ejecución la imagen de acceso `/images/auth/login-portal-bg-alt.png`, cuya existencia en `public` se confirmó. No se cambió el esquema ni se ejecutaron migraciones en la fase funcional.
