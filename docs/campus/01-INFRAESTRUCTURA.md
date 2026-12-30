# Bloque A — Infraestructura del aula virtual

Estado: diseño inicial aprobado el 17-12-2026, ampliación 16.11 aplicada en ambas bases el 22-12-2026. 3 tablas; 33 columnas.

La configuración adicional es `periodos_academicos.dias_acceso_post_cierre SMALLINT UNSIGNED NOT NULL DEFAULT 30`, migración incremental #1. Una aula virtual por grupo, no por matrícula. Crear automáticamente desde la asignación docente autorizada a un grupo válido, incluso sin matrícula, o cuando terminó fecha_fin_matricula (si existe) y hay matrículas activas. Administración puede crear anticipadamente de forma excepcional. Activar al comenzar el grupo si terminó el plazo de matrícula y existe matrícula activa; al concluir el último día de clase, cerrar estudiantes para nuevas acciones. Ventana de consulta solo lectura desde cierre durante días definidos por período, luego archivo y sin acceso estudiantil. Docente autorizado puede revisar/calificar entregas existentes mientras cerrada y reutilizar contenido archivado; después del archivo no edición ordinaria. Si fecha_fin_matricula no definida, no disparar activación. Scheduler y verificación servidor; no depender solo del cron. Creación idempotente con UNIQUE grupo_id. Secciones planas, Información general inicial; copiar contenido seleccionado a nuevo borrador, nunca registros de estudiantes. El grupo y período se derivan, no almacenar copias redundantes.

## Diccionario y relaciones

Primera migración: `add_dias_acceso_post_cierre_to_periodos_academicos_table`. Solo agregar el campo indicado arriba, y down solo quitarlo; no recrear períodos.

### 02. `aulas_virtuales`
Modelo: `AulaVirtual`; migración original: `create_aulas_virtuales_table`; ampliación incremental #44: `2026_12_22_000044_add_portadas_to_aulas_virtuales_table.php`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `grupo_id` | BIGINT UNSIGNED | No | FK → grupos.id |
| `descripcion` | TEXT | Sí | NULL |
| `estado` | VARCHAR(20) | No | preparacion |
| `activada_at` | DATETIME | Sí | NULL |
| `cerrada_at` | DATETIME | Sí | NULL |
| `acceso_estudiantes_hasta` | DATETIME | Sí | NULL |
| `archivada_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `portada_clave` | VARCHAR(50) | Sí | NULL; clave del catálogo institucional |
| `portada_color` | CHAR(7) | Sí | NULL; color hexadecimal #RRGGBB autorizado |
| `portada_archivo_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_archivos.id |

**Claves, índices y restricciones**

- FK `fk_c01_01`: `grupo_id` → `grupos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c01_01` (grupo_id).
- INDEX `ix_c01_01` (estado, acceso_estudiantes_hasta).
- INDEX no único `ix_fk_c01_02` (portada_archivo_id).
- FK `fk_c01_02`: `portada_archivo_id` → `aula_archivos.id`; DELETE NO ACTION, UPDATE NO ACTION predeterminadas, sin cláusulas explícitas en la migración. Excepción aprobada el 22-12-2026 para compatibilidad con el CHECK de MySQL 8.0.30.
- CHECK `ck_c01_01`: `((portada_clave IS NOT NULL) + (portada_color IS NOT NULL) + (portada_archivo_id IS NOT NULL)) <= 1`.

**Reglas:** Estados: preparacion, activa, cerrada, archivada. Una por grupo, creada automáticamente al asignar un docente autorizado a un grupo válido, incluso sin matrículas, o después del cierre de matrícula si existe matrícula activa. Creación anticipada administrativa excepcional. La activación exige inicio del grupo, cierre de matrícula y matrícula activa. Transiciones por servicio/scheduler idempotente. Las fechas registran los hitos reales; acceso_estudiantes_hasta se fija al cierre según dias_acceso_post_cierre del período. No retroceder estados de forma ordinaria. No acceso estudiantil durante preparación ni archivo.

**Personalización visual (16.11):** las tres columnas NULL representan la apariencia automática. El CHECK permite como máximo una modalidad. `GestionarPortadaAulaService` valida la clave de catálogo y el color de la paleta, o vincula un archivo privado nuevo y disponible del contexto del aula mediante `AulaVirtual::portadaArchivo()`. La edición queda limitada al docente vigente de un aula en preparación o activa. La consulta y el reemplazo respetan H04 y H05. La infraestructura, el servicio y la interfaz están implementados.

### 03. `aula_secciones`
Modelo: `AulaSeccion`; migración: `create_aula_secciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_virtual_id` | BIGINT UNSIGNED | No | FK → aulas_virtuales.id |
| `titulo` | VARCHAR(150) | No | Sin default |
| `descripcion` | TEXT | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `estado` | VARCHAR(20) | No | borrador |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c02_01`: `aula_virtual_id` → `aulas_virtuales.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c02_01` (aula_virtual_id, orden).

**Reglas:** Estados borrador/publicada; sección inicial Información general, publicada, con acceso condicionado al aula. Orden positivo; reordenar transaccionalmente. Sin secciones anidadas. No retirar físicamente una sección que contenga cualquier registro histórico.

### 04. `aula_contenidos`
Modelo: `AulaContenido`; migración: `create_aula_contenidos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_seccion_id` | BIGINT UNSIGNED | No | FK → aula_secciones.id |
| `tipo` | VARCHAR(30) | No | Sin default |
| `titulo` | VARCHAR(200) | No | Sin default |
| `descripcion` | LONGTEXT | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `estado` | VARCHAR(20) | No | borrador |
| `creado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `publicado_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `deleted_at` | TIMESTAMP | Sí | NULL; SoftDeletes |

**Claves, índices y restricciones**

- FK `fk_c03_01`: `aula_seccion_id` → `aula_secciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c03_02`: `creado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c03_01` (aula_seccion_id, orden).
- INDEX `ix_c03_02` (aula_seccion_id, estado).
- INDEX `ix_fk_c03_02` (creado_por).

**Reglas:** Tipos material/tarea/evaluacion/foro/actividad_manual; estado borrador/publicado. Validar tipo y subtipo correspondiente antes de publicar; publicación y visibilidad condicionadas a sección y aula. No duplicar título/descripcion en subtipos. Soft delete conserva referencias. Orden positivo.


### 16.13.C · 29 de diciembre de 2026

ListarAulasAutorizadasService::estadosPermitidos suministra las opciones y la lista de validación de Mis aulas. El docente conserva preparación, activa, cerrada y archivada. El estudiante dispone de activa y cerrada. La consulta aplica además la matrícula y el plazo de acceso. La miniatura junto al selector móvil comparte la URL temporal de la vista previa, con recorte centrado y liberación al reemplazar o cerrar.
