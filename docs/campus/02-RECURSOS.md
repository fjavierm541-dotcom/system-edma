# Bloque B — Recursos y almacenamiento

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 5 tablas; 47 columnas.

Infraestructura única de archivos privados; nombre almacenado se deriva de ruta, no duplicar bytes en MySQL. Límites iniciales propuestos/configurables por Laravel (no columnas): documentos 25 MB, imágenes 10 MB, audios 20 MB, videos cortos 50 MB por archivo. Recomendar enlaces de videos; audio directo esencial. Definir allowlist real MIME/extensión, tamaño, cuota y análisis de seguridad según infraestructura; no confiar en cliente. Estado pendiente antes de completar validaciones, disponible después; rechazado no descargable. Utilizar autorización por contexto, no por conocer ID o URL. No reemplazar bytes compartidos ni borrar referencias históricas; nuevo archivo para reemplazo. Evitar acceso por ID de archivo sin comprobar vínculo. No guardar contraseñas ni datos personales en rutas. Anuncios sin comentarios, lectura confirmada ni participación evaluada; pueden fijarse y programarse.

## Diccionario y relaciones

### 05. `aula_archivos`
Modelo: `AulaArchivo`; migración: `create_aula_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `disco` | VARCHAR(50) | No | Sin default |
| `ruta_archivo` | VARCHAR(500) | No | Sin default |
| `nombre_original` | VARCHAR(255) | No | Sin default |
| `extension` | VARCHAR(20) | No | Sin default |
| `mime_type` | VARCHAR(100) | No | Sin default |
| `tamano_bytes` | BIGINT UNSIGNED | No | Sin default |
| `sha256` | CHAR(64) | Sí | NULL |
| `estado` | VARCHAR(20) | No | pendiente |
| `subido_por` | BIGINT UNSIGNED | No | FK → users.id |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c04_01`: `subido_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c04_01` (disco, ruta_archivo).
- INDEX `ix_c04_01` (estado).
- INDEX `ix_c04_02` (sha256).
- INDEX `ix_fk_c04_01` (subido_por).

**Reglas:** Estado pendiente/disponible/rechazado. Solo disponible puede vincularse a material, evidencia confirmada o imagen de portada autorizada. Ruta única e inmutable por disco. No blobs. Validar y almacenar de forma privada, no exponer rutas, no confiar en nombre/MIME cliente. SHA-256 opcional; no unicidad global ni deduplicación que revele archivos ajenos. Limpieza segura de huérfanos considerando todas las referencias, incluidos históricos.

**Ampliación 16.11 (22-12-2026):** `AulaArchivo::aulasComoPortada()` es la relación inversa de `aulas_virtuales.portada_archivo_id`; la FK `fk_c01_02` usa NO ACTION predeterminadas por compatibilidad con `ck_c01_01`. El servicio implementado valida formato, MIME real, tamaño y dimensiones, crea un archivo privado del contexto correspondiente y controla la consulta mediante autorización del aula (H05). El reemplazo y la restauración conservan el archivo anterior hasta confirmar la transacción. La limpieza de huérfanos comprueba también las referencias de portadas y bloquea el registro antes de retirar archivos. No se aceptan IDs arbitrarios ni se sobrescriben bytes existentes.

### 06. `aula_materiales`
Modelo: `AulaMaterial`; migración: `create_aula_materiales_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_contenido_id` | BIGINT UNSIGNED | No | FK → aula_contenidos.id |
| `tipo_recurso` | VARCHAR(20) | No | Sin default |
| `archivo_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_archivos.id |
| `url_externa` | VARCHAR(2048) | Sí | NULL |
| `contenido_texto` | TEXT | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c05_01`: `aula_contenido_id` → `aula_contenidos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c05_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c05_01` (aula_contenido_id).
- INDEX `ix_fk_c05_02` (archivo_id).

**Reglas:** Tipo documento/imagen/audio/video/enlace/texto. Exactamente una fuente apropiada (archivo para los cuatro tipos multimedia, URL para enlace, texto para texto). Validar por servicio y CHECK locales compatibles; contenido tipo material.

### 07. `aula_archivos_vinculos`
Modelo: `AulaArchivoVinculo`; migración: `create_aula_archivos_vinculos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_contenido_id` | BIGINT UNSIGNED | No | FK → aula_contenidos.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `titulo_visible` | VARCHAR(255) | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c06_01`: `aula_contenido_id` → `aula_contenidos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c06_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c06_01` (aula_contenido_id, archivo_id).
- INDEX `ix_c06_01` (aula_contenido_id, orden).
- INDEX `ix_fk_c06_02` (archivo_id).

**Reglas:** Referencias de archivos adicionales en instrucciones/contenidos. Orden positivo. No sustituir bytes de archivo compartido; copia de contenido solamente enlaza recursos docentes autorizados.

### 08. `aula_anuncios`
Modelo: `AulaAnuncio`; migración: `create_aula_anuncios_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_virtual_id` | BIGINT UNSIGNED | No | FK → aulas_virtuales.id |
| `titulo` | VARCHAR(200) | No | Sin default |
| `contenido` | LONGTEXT | No | Sin default |
| `creado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `publicado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `estado` | VARCHAR(20) | No | borrador |
| `fijado` | BOOLEAN | No | FALSE |
| `publicar_at` | DATETIME | Sí | NULL |
| `publicado_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `deleted_at` | TIMESTAMP | Sí | NULL; SoftDeletes |

**Claves, índices y restricciones**

- FK `fk_c07_01`: `aula_virtual_id` → `aulas_virtuales.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c07_02`: `creado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c07_03`: `publicado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c07_01` (aula_virtual_id, estado, publicado_at).
- INDEX `ix_c07_02` (estado, publicar_at).
- INDEX `ix_fk_c07_02` (creado_por).
- INDEX `ix_fk_c07_03` (publicado_por).

**Reglas:** Estados borrador/programado/publicado. En programado exigir publicar_at; publicación programada idempotente y registro de autor/fecha (si programada, atribuir al usuario autorizante). Fijado ordena primero; solo acceso autorizado. Sin comentarios ni confirmaciones de lectura. Soft delete.

### 09. `aula_anuncio_archivos`
Modelo: `AulaAnuncioArchivo`; migración: `create_aula_anuncio_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_anuncio_id` | BIGINT UNSIGNED | No | FK → aula_anuncios.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `titulo_visible` | VARCHAR(255) | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c08_01`: `aula_anuncio_id` → `aula_anuncios.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c08_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c08_01` (aula_anuncio_id, archivo_id).
- INDEX `ix_c08_01` (aula_anuncio_id, orden).
- INDEX `ix_fk_c08_02` (archivo_id).

**Reglas:** Adjuntos privados; mismo contexto y permisos del anuncio.


### 16.13.C · 29 de diciembre de 2026

La ruta POST campus.aulas.contenidos.importar.resumen valida el token, la gestión en destino y la consulta docente en origen. Devuelve conteos únicos por tipo, inclusiones automáticas, secciones y bloques necesarios. La firma vincula el token de la operación al plan efectivo. Al confirmar se recalcula el plan dentro de la transacción y se verifica antes de copiar. La vista previa excluye rutas privadas, evidencias e historial académico.

Los paneles enlazan a Contenidos mediante #anuncio-{id}. El navegador solo enfoca y resalta tarjetas ya autorizadas y renderizadas. Un anuncio programado queda fuera del listado estudiantil hasta la fecha de publicación.
