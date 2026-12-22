# Bloque A — Infraestructura del aula virtual

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 3 tablas; 30 columnas.

La configuración adicional es `periodos_academicos.dias_acceso_post_cierre SMALLINT UNSIGNED NOT NULL DEFAULT 30`, migración incremental #1. Una aula virtual por grupo, no por matrícula. Crear automáticamente desde la asignación docente autorizada a un grupo válido, incluso sin matrícula, o cuando terminó fecha_fin_matricula (si existe) y hay matrículas activas. Administración puede crear anticipadamente de forma excepcional. Activar al comenzar el grupo si terminó el plazo de matrícula y existe matrícula activa; al concluir el último día de clase, cerrar estudiantes para nuevas acciones. Ventana de consulta solo lectura desde cierre durante días definidos por período, luego archivo y sin acceso estudiantil. Docente autorizado puede revisar/calificar entregas existentes mientras cerrada y reutilizar contenido archivado; después del archivo no edición ordinaria. Si fecha_fin_matricula no definida, no disparar activación. Scheduler y verificación servidor; no depender solo del cron. Creación idempotente con UNIQUE grupo_id. Secciones planas, Información general inicial; copiar contenido seleccionado a nuevo borrador, nunca registros de estudiantes. El grupo y período se derivan, no almacenar copias redundantes.

## Diccionario y relaciones

Primera migración: `add_dias_acceso_post_cierre_to_periodos_academicos_table`. Solo agregar el campo indicado arriba, y down solo quitarlo; no recrear períodos.

### 02. `aulas_virtuales`
Modelo: `AulaVirtual`; migración: `create_aulas_virtuales_table`.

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

**Claves, índices y restricciones**

- FK `fk_c01_01`: `grupo_id` → `grupos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c01_01` (grupo_id).
- INDEX `ix_c01_01` (estado, acceso_estudiantes_hasta).

**Reglas:** Estados: preparacion, activa, cerrada, archivada. Una por grupo, creada automáticamente al asignar un docente autorizado a un grupo válido, incluso sin matrículas, o después del cierre de matrícula si existe matrícula activa. Creación anticipada administrativa excepcional. La activación exige inicio del grupo, cierre de matrícula y matrícula activa. Transiciones por servicio/scheduler idempotente. Las fechas registran los hitos reales; acceso_estudiantes_hasta se fija al cierre según dias_acceso_post_cierre del período. No retroceder estados de forma ordinaria. No acceso estudiantil durante preparación ni archivo.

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

