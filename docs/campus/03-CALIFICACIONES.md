# Bloque C — Actividades y calificaciones

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 5 tablas; 59 columnas.

Libro común de notas, una fila por actividad/matrícula. Puntos acumulables en bloques opcionales (parciales) o sin bloque; docente puede usar 100 puntos en una única actividad o varios parciales de 100. No ponderaciones automáticas ni indicador global de rendimiento del Campus. Reporte descargable: estudiantes, actividades, puntos máximos y notas vigentes corregidas; resultado por parcial = suma de puntos obtenidos / suma de máximos aplicables ×100; excluir exoneradas también del denominador; pendientes no cero y resultado provisional. Promedio general de parciales completos cuando corresponda; si hay un solo esquema, resultado único. Si mezcla parciales y actividades sin bloque, presentar sin parcial por separado, no inventar ponderación global. Calificación oficial independiente y registrada por docente según regla institucional (entero 0–100); no modificar automáticamente calificaciones_finales aunque tenga DECIMAL(5,2). Publicación individual/masiva controlada: solo titular consulta propia nota publicada; correcciones publicadas explícitas y auditadas. Archivo de feedback opcional (texto/documento/audio).

Al registrar la nota final oficial, Laravel debe aplicar `round($nota, 0, PHP_ROUND_HALF_UP)` (80.49 → 80 y 80.50 → 81). Se conserva `calificaciones_finales.nota_final` como `DECIMAL(5,2)` y la precisión de las notas de cada actividad del Campus.

## Diccionario y relaciones

### 10. `aula_bloques_calificacion`
Modelo: `AulaBloqueCalificacion`; migración: `create_aula_bloques_calificacion_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_virtual_id` | BIGINT UNSIGNED | No | FK → aulas_virtuales.id |
| `titulo` | VARCHAR(150) | No | Sin default |
| `descripcion` | TEXT | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c09_01`: `aula_virtual_id` → `aulas_virtuales.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c09_01` (aula_virtual_id, titulo).
- INDEX `ix_c09_01` (aula_virtual_id, orden).

**Reglas:** Parciales/bloques opcionales, sin número fijo ni ponderaciones impuestas. Orden positivo.

### 11. `aula_actividades`
Modelo: `AulaActividad`; migración: `create_aula_actividades_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_contenido_id` | BIGINT UNSIGNED | No | FK → aula_contenidos.id |
| `aula_bloque_calificacion_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_bloques_calificacion.id |
| `categoria` | VARCHAR(30) | No | Sin default |
| `categoria_otro` | VARCHAR(100) | Sí | NULL |
| `puntos_maximos` | DECIMAL(10,2) | Sí | NULL |
| `fecha_actividad` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c10_01`: `aula_contenido_id` → `aula_contenidos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c10_02`: `aula_bloque_calificacion_id` → `aula_bloques_calificacion.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c10_01` (aula_contenido_id).
- INDEX `ix_c10_01` (aula_bloque_calificacion_id, categoria).
- INDEX `ix_c10_02` (fecha_actividad).

**Reglas:** Categorías tarea/examen/quiz/prueba/exposicion/proyecto/participacion/asistencia/evaluacion_oral/practica/recuperacion/reposicion/otros. categoria_otro solo para otros y obligatorio en ese caso. Tipo de contenido tarea/evaluacion/actividad_manual. Bloque debe pertenecer a misma aula. Puntos >0, NULL = no calificable, sin bloque en ese caso. fecha_actividad solo actividad manual; fechas tarea/evaluación en sus subtipos. No alterar valor después de intentos o calificaciones por vía normal.

### 12. `aula_calificaciones`
Modelo: `AulaCalificacion`; migración: `create_aula_calificaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_actividad_id` | BIGINT UNSIGNED | No | FK → aula_actividades.id |
| `matricula_id` | BIGINT UNSIGNED | No | FK → matriculas.id |
| `puntos_obtenidos` | DECIMAL(10,2) | Sí | NULL |
| `estado` | VARCHAR(20) | No | pendiente |
| `origen_puntuacion` | VARCHAR(20) | Sí | NULL |
| `retroalimentacion` | TEXT | Sí | NULL |
| `calificada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `calificada_at` | DATETIME | Sí | NULL |
| `publicada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `publicada_at` | DATETIME | Sí | NULL |
| `primera_publicacion_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c11_01`: `aula_actividad_id` → `aula_actividades.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c11_02`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c11_03`: `calificada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c11_04`: `publicada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c11_01` (aula_actividad_id, matricula_id).
- INDEX `ix_c11_01` (matricula_id, estado).
- INDEX `ix_c11_02` (aula_actividad_id, publicada_at).
- INDEX `ix_fk_c11_03` (calificada_por).
- INDEX `ix_fk_c11_04` (publicada_por).

**Reglas:** Estados pendiente/calificada/no_entregada/exonerada. Origen manual/tarea/evaluacion/ajuste_manual o NULL. Pendiente/exonerada sin puntuación; no_entregada NULL o cero según resolución docente, no confundir con cero evaluado. Calificada requiere puntuación 0..máximo. Primera publicación no se borra; publicada_at indica visibilidad vigente. No sobrescribir ajustes manuales ni puntajes ya publicados de forma silenciosa. Sin borrado ordinario.

### 13. `aula_historial_calificaciones`
Modelo: `AulaHistorialCalificacion`; migración: `create_aula_historial_calificaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_calificacion_id` | BIGINT UNSIGNED | No | FK → aula_calificaciones.id |
| `tipo_cambio` | VARCHAR(30) | No | Sin default |
| `puntos_anteriores` | DECIMAL(10,2) | Sí | NULL |
| `puntos_nuevos` | DECIMAL(10,2) | Sí | NULL |
| `estado_anterior` | VARCHAR(20) | Sí | NULL |
| `estado_nuevo` | VARCHAR(20) | Sí | NULL |
| `origen_anterior` | VARCHAR(20) | Sí | NULL |
| `origen_nuevo` | VARCHAR(20) | Sí | NULL |
| `retroalimentacion_anterior` | TEXT | Sí | NULL |
| `retroalimentacion_nueva` | TEXT | Sí | NULL |
| `publicada_anterior_at` | DATETIME | Sí | NULL |
| `publicada_nueva_at` | DATETIME | Sí | NULL |
| `motivo` | TEXT | Sí | NULL |
| `cambiado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `cambiado_at` | DATETIME | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c12_01`: `aula_calificacion_id` → `aula_calificaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c12_02`: `cambiado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c12_01` (aula_calificacion_id, cambiado_at).
- INDEX `ix_fk_c12_02` (cambiado_por).

**Reglas:** Tipos registro/correccion/recalculo/publicacion/retiro_publicacion. Estados/orígenes consistentes con tabla principal (incluye tarea). Motivo obligatorio para rectificación de publicada; cambiado_por NULL solo acción del sistema identificable. Transacción junto con actualización; solo agregar registros.

### 14. `aula_calificacion_archivos`
Modelo: `AulaCalificacionArchivo`; migración: `create_aula_calificacion_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_calificacion_id` | BIGINT UNSIGNED | No | FK → aula_calificaciones.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `titulo_visible` | VARCHAR(255) | Sí | NULL |
| `orden` | INT UNSIGNED | No | 1 |
| `agregado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `retirado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `retirado_at` | DATETIME | Sí | NULL |
| `motivo_retiro` | TEXT | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c13_01`: `aula_calificacion_id` → `aula_calificaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c13_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c13_03`: `agregado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c13_04`: `retirado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c13_01` (aula_calificacion_id, retirado_at, orden).
- INDEX `ix_fk_c13_02` (archivo_id).
- INDEX `ix_fk_c13_03` (agregado_por).
- INDEX `ix_fk_c13_04` (retirado_por).

**Reglas:** Retroalimentación privada. Evitar asociación activa duplicada mediante lock/servicio; no UNIQUE simple porque puede reincorporarse archivo retirado. Retiro conserva registro, actor, fecha, motivo. No borrar archivo referenciado. Docente y titular autorizado, sin acceso de otros estudiantes.

