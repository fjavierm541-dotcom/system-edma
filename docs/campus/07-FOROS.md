# Bloque G — Foros

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 3 tablas; 28 columnas.

Foros por contenido, fechas opcionales, publicaciones textuales, un nivel de respuestas. Recursos multimedia de docente en instrucciones; estudiantes sin adjuntos. Autor modifica/retira su publicación mientras abierto; moderador oculta/restaura y no cambia texto de otros. Historial de moderación/edición. Sin likes, mensajes privados, chat, confirmaciones de lectura ni nota automática. Evaluación de participación solo mediante actividad manual separada. Copia de foro sin publicaciones ni historial. Cerrada solo consulta según ventana; archivada sin acceso de estudiante. No añadir eventos de foro al calendario por defecto.

## Diccionario y relaciones

### 41. `aula_foros`
Modelo: `AulaForo`; migración: `create_aula_foros_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_contenido_id` | BIGINT UNSIGNED | No | FK → aula_contenidos.id |
| `disponible_desde` | DATETIME | Sí | NULL |
| `cierre_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c40_01`: `aula_contenido_id` → `aula_contenidos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c40_01` (aula_contenido_id).
- INDEX `ix_c40_01` (cierre_at).

**Reglas:** Contenido tipo foro; fechas ordenadas cuando informadas; estado derivado publicación/fechas/aula. Si no fechas, sigue disponibilidad aula. Cerrar anticipadamente por cierre_at, reabrir solo activa. No adjuntos estudiantiles; recursos docente en contenido.

### 42. `aula_foro_participaciones`
Modelo: `AulaForoParticipacion`; migración: `create_aula_foro_participaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_foro_id` | BIGINT UNSIGNED | No | FK → aula_foros.id |
| `autor_id` | BIGINT UNSIGNED | No | FK → users.id |
| `matricula_id` | BIGINT UNSIGNED | Sí | NULL; FK → matriculas.id |
| `participacion_padre_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_foro_participaciones.id |
| `contenido` | TEXT | No | Sin default |
| `estado` | VARCHAR(20) | No | visible |
| `editada_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c41_01`: `aula_foro_id` → `aula_foros.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c41_02`: `autor_id` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c41_03`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c41_04`: `participacion_padre_id` → `aula_foro_participaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c41_01` (aula_foro_id, estado, created_at).
- INDEX `ix_c41_02` (participacion_padre_id, estado, created_at).
- INDEX `ix_c41_03` (autor_id, aula_foro_id).
- INDEX `ix_fk_c41_03` (matricula_id).

**Reglas:** Estado visible/oculta/retirada. Matricula obligatoria para autor estudiante, NULL para docente/administración actuando como tales. Padre NULL publicación principal; respuesta a raíz del mismo foro, no anidación, no autorreferencia. Solo texto no vacío y sanitizado. Autor puede editar/retirar propia publicación en foro abierto; moderador oculta/restaura sin alterar texto. Mantener placeholder para raíz retirada/oculta con respuestas. Sin borrar histórico.

### 43. `aula_foro_historial_participaciones`
Modelo: `AulaForoHistorialParticipacion`; migración: `create_aula_foro_historial_participaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_foro_participacion_id` | BIGINT UNSIGNED | No | FK → aula_foro_participaciones.id |
| `accion` | VARCHAR(20) | No | Sin default |
| `contenido_anterior` | TEXT | Sí | NULL |
| `contenido_nuevo` | TEXT | Sí | NULL |
| `estado_anterior` | VARCHAR(20) | No | Sin default |
| `estado_nuevo` | VARCHAR(20) | No | Sin default |
| `motivo` | TEXT | Sí | NULL |
| `cambiado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `cambiado_at` | DATETIME | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c42_01`: `aula_foro_participacion_id` → `aula_foro_participaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c42_02`: `cambiado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c42_01` (aula_foro_participacion_id, cambiado_at).
- INDEX `ix_fk_c42_02` (cambiado_por).

**Reglas:** Acción edicion/ocultacion/restauracion/retiro; motivo obligatorio moderación; historial original y cambio en transacción. Solo agregar, acceso restringido.

