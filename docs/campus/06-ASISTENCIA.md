# Bloque F — Asistencia

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 3 tablas; 35 columnas.

Sesiones previstas a partir de horario y fechas del grupo; recuperar horarios adicionales, reprogramar antes de registrar, cancelar con motivo. Generación idempotente, no crear calendario separado. En el inicio de una sesión generar listado histórico de matrículas activas en el grupo en ese momento; usar cambios de grupo y estados, no inventar pertenencia si faltan históricos. Una asistencia por sesión y matrícula. Sin notas, sin sanciones automáticas, sin documentos justificativos; observación opcional. Sin apartado de asistencia del estudiante. Docente y Administración consultan y descargan resumen. Solo sesiones con registro completo, excluidas canceladas y pendientes; tardanza cuenta como asistencia, justificada como ausencia. Fórmula (presente+tardanza)/sesiones contabilizadas ×100; si no hay denominador mostrar sin información. Correcciones históricas; docente durante activa, Administración después cierre. No llevar asistencia a libro; docente puede usar actividad manual de categoría asistencia si decide.

## Diccionario y relaciones

### 38. `aula_sesiones_clase`
Modelo: `AulaSesionClase`; migración: `create_aula_sesiones_clase_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_virtual_id` | BIGINT UNSIGNED | No | FK → aulas_virtuales.id |
| `inicio_at` | DATETIME | No | Sin default |
| `fin_at` | DATETIME | No | Sin default |
| `estado` | VARCHAR(20) | No | programada |
| `observaciones` | TEXT | Sí | NULL |
| `creado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `listado_generado_at` | DATETIME | Sí | NULL |
| `registrada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `registrada_at` | DATETIME | Sí | NULL |
| `cancelada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `cancelada_at` | DATETIME | Sí | NULL |
| `motivo_cancelacion` | TEXT | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c37_01`: `aula_virtual_id` → `aulas_virtuales.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c37_02`: `creado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c37_03`: `registrada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c37_04`: `cancelada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c37_01` (aula_virtual_id, inicio_at).
- INDEX `ix_c37_01` (aula_virtual_id, estado, inicio_at).
- INDEX `ix_fk_c37_02` (creado_por).
- INDEX `ix_fk_c37_03` (registrada_por).
- INDEX `ix_fk_c37_04` (cancelada_por).

**Reglas:** Estados programada/registrada/cancelada. Generación automática desde fechas/horarios del grupo, idempotente. Fin > inicio, sin superposición, ajuste antes de registrar, recuperación adicional manual autorizada. Cancelar conserva datos/motivo/actor/fecha. Registrada requiere listado completo. No alterar silenciosamente sesión registrada. Autor NULL solo generación de sistema.

### 39. `aula_asistencias`
Modelo: `AulaAsistencia`; migración: `create_aula_asistencias_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_sesion_clase_id` | BIGINT UNSIGNED | No | FK → aula_sesiones_clase.id |
| `matricula_id` | BIGINT UNSIGNED | No | FK → matriculas.id |
| `estado` | VARCHAR(25) | No | pendiente |
| `observaciones` | TEXT | Sí | NULL |
| `registrado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `registrado_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c38_01`: `aula_sesion_clase_id` → `aula_sesiones_clase.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c38_02`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c38_03`: `registrado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c38_01` (aula_sesion_clase_id, matricula_id).
- INDEX `ix_c38_01` (matricula_id, estado).
- INDEX `ix_fk_c38_03` (registrado_por).

**Reglas:** Estados pendiente/presente/ausente/tardanza/ausente_justificada. Listado generado con membresía histórica al inicio de sesión, no solo grupo actual. Observación opcional, sin archivos. Pendiente no es ausente. Cierre de sesión exige resolver pendientes; correcciones posteriores llevan historial.

### 40. `aula_historial_asistencias`
Modelo: `AulaHistorialAsistencia`; migración: `create_aula_historial_asistencias_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_asistencia_id` | BIGINT UNSIGNED | No | FK → aula_asistencias.id |
| `estado_anterior` | VARCHAR(25) | No | Sin default |
| `estado_nuevo` | VARCHAR(25) | No | Sin default |
| `observaciones_anteriores` | TEXT | Sí | NULL |
| `observaciones_nuevas` | TEXT | Sí | NULL |
| `motivo` | TEXT | No | Sin default |
| `cambiado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `cambiado_at` | DATETIME | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c39_01`: `aula_asistencia_id` → `aula_asistencias.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c39_02`: `cambiado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c39_01` (aula_asistencia_id, cambiado_at).
- INDEX `ix_fk_c39_02` (cambiado_por).

**Reglas:** Historial solo agregar; corrección y auditoría atómicas, motivo obligatorio. Docente asignado corrige mientras aula activa; después cierre administración autorizada.
## 16.16 · Generar sesiones

 En Asistencia, el docente de un aula activa puede previsualizar los turnos activos del grupo, excluir fechas no lectivas y confirmar la selección. Se vuelven a consultar permisos, fechas, horarios y conflictos bajo bloqueo transaccional. Se conservan las sesiones previas, la creación manual y la exclusión del calendario. El listado queda pendiente de registro.
