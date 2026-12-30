# Bloque D — Tareas y entregas

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 8 tablas; 74 columnas.

El docente configura disponibilidad, fecha límite y cierre duro, modalidades (puede mezclarlas), intentos y reenvíos. Fecha límite distingue puntual/tardía; no penalización automática. Una entrega principal y versiones: solo el borrador es editable; envío confirmado consume un intento, conserva archivos, texto, enlaces y fecha límite aplicada. Devolver para corregir con motivo y autorización adicional si corresponde. Calificar cada intento y consolidar mejor/primero/ultimo/promedio; pendientes no son cero; cálculo definitivo exige notas necesarias; preservar nota publicada anterior hasta confirmar cambios conforme al libro. Prácticas no calificables reciben comentarios; presencial sin envío ficticio. Excepciones individuales auditable; vigentes no saltan cierre ni permisos. La calificación consolidada lleva origen tarea, o manual/ajuste_manual si docente decide. No copiar entregas ni historial entre aulas.

## Diccionario y relaciones

### 15. `aula_tareas`
Modelo: `AulaTarea`; migración: `create_aula_tareas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_actividad_id` | BIGINT UNSIGNED | No | FK → aula_actividades.id |
| `disponible_desde` | DATETIME | Sí | NULL |
| `fecha_limite` | DATETIME | Sí | NULL |
| `cierre_entregas` | DATETIME | Sí | NULL |
| `permite_tardias` | BOOLEAN | No | FALSE |
| `permite_reenvio` | BOOLEAN | No | FALSE |
| `intentos_maximos` | SMALLINT UNSIGNED | Sí | 1 |
| `metodo_calificacion_intentos` | VARCHAR(20) | No | mejor |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c14_01`: `aula_actividad_id` → `aula_actividades.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c14_01` (aula_actividad_id).
- INDEX `ix_c14_01` (fecha_limite).
- INDEX `ix_c14_02` (cierre_entregas).

**Reglas:** Actividad tipo tarea. Fechas ordenadas; sin fecha_limite no hay tardía; sin tardías no configurar cierre ordinario posterior a fecha límite. NULL intentos=ilimitado; finito >=1. Método mejor/primero/ultimo/promedio. Reenvío voluntario solo si permite_reenvio o excepción; no cambiar retroactivamente envíos válidos. Siempre límite cierre aula.

### 16. `aula_tarea_modalidades`
Modelo: `AulaTareaModalidad`; migración: `create_aula_tarea_modalidades_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_id` | BIGINT UNSIGNED | No | FK → aula_tareas.id |
| `modalidad` | VARCHAR(30) | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c15_01`: `aula_tarea_id` → `aula_tareas.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c15_01` (aula_tarea_id, modalidad).

**Reglas:** Modalidades documento/imagen/audio/video/texto/enlace/presencial. Al menos una antes de publicar; varias permitidas, no todas obligatorias. Exclusivamente presencial evalúa manualmente sin intentos ficticios; combinación digital/presencial permitida.

### 17. `aula_tarea_entregas`
Modelo: `AulaTareaEntrega`; migración: `create_aula_tarea_entregas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_id` | BIGINT UNSIGNED | No | FK → aula_tareas.id |
| `matricula_id` | BIGINT UNSIGNED | No | FK → matriculas.id |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c16_01`: `aula_tarea_id` → `aula_tareas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c16_02`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c16_01` (aula_tarea_id, matricula_id).
- INDEX `ix_fk_c16_02` (matricula_id).

**Reglas:** Una relación por tarea/matrícula. Puede existir antes de enviar para excepción. No almacenar nota/estado duplicado.

### 18. `aula_tarea_entrega_versiones`
Modelo: `AulaTareaEntregaVersion`; migración: `create_aula_tarea_entrega_versiones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_entrega_id` | BIGINT UNSIGNED | No | FK → aula_tarea_entregas.id |
| `numero_intento` | INT UNSIGNED | No | Sin default |
| `estado` | VARCHAR(20) | No | borrador |
| `contenido_texto` | LONGTEXT | Sí | NULL |
| `enviada_at` | DATETIME | Sí | NULL |
| `fecha_limite_aplicada` | DATETIME | Sí | NULL |
| `puntos_obtenidos` | DECIMAL(10,2) | Sí | NULL |
| `retroalimentacion` | TEXT | Sí | NULL |
| `calificada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `calificada_at` | DATETIME | Sí | NULL |
| `devuelta_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `devuelta_at` | DATETIME | Sí | NULL |
| `motivo_devolucion` | TEXT | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c17_01`: `aula_tarea_entrega_id` → `aula_tarea_entregas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c17_02`: `calificada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c17_03`: `devuelta_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c17_01` (aula_tarea_entrega_id, numero_intento).
- INDEX `ix_c17_01` (aula_tarea_entrega_id, estado).
- INDEX `ix_c17_02` (enviada_at).
- INDEX `ix_fk_c17_02` (calificada_por).
- INDEX `ix_fk_c17_03` (devuelta_por).

**Reglas:** Estado borrador/enviada. Máximo un borrador bajo lock, números consecutivos; borrador no consume intento, confirmar consume uno. Al enviar congelar texto, archivos, enlaces, fecha_limite_aplicada (vigente, incluye prórroga); tardía si enviada_at supera esta fecha. Devolución actor/fecha/motivo; crea nueva versión para corrección con permiso/intentos disponibles. Puntos 0..máximo, NULL pendiente o práctica no calificable. Preservar evidencias confirmadas.

### 19. `aula_tarea_entrega_archivos`
Modelo: `AulaTareaEntregaArchivo`; migración: `create_aula_tarea_entrega_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_entrega_version_id` | BIGINT UNSIGNED | No | FK → aula_tarea_entrega_versiones.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c18_01`: `aula_tarea_entrega_version_id` → `aula_tarea_entrega_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c18_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c18_01` (aula_tarea_entrega_version_id, archivo_id).
- INDEX `ix_c18_01` (aula_tarea_entrega_version_id, orden).
- INDEX `ix_fk_c18_02` (archivo_id).

**Reglas:** Validar modalidades de tarea, archivos disponibles, límites y propiedad. Modificar adjuntos solo en borrador. Evidencias privadas.

### 20. `aula_tarea_entrega_enlaces`
Modelo: `AulaTareaEntregaEnlace`; migración: `create_aula_tarea_entrega_enlaces_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_entrega_version_id` | BIGINT UNSIGNED | No | FK → aula_tarea_entrega_versiones.id |
| `url_externa` | VARCHAR(2048) | No | Sin default |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c19_01`: `aula_tarea_entrega_version_id` → `aula_tarea_entrega_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c19_01` (aula_tarea_entrega_version_id, orden).

**Reglas:** HTTP/HTTPS válidos; evitar duplicado en versión mediante validación. No modificar después de envío. No garantizar persistencia de recursos externos.

### 21. `aula_tarea_excepciones`
Modelo: `AulaTareaExcepcion`; migración: `create_aula_tarea_excepciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_entrega_id` | BIGINT UNSIGNED | No | FK → aula_tarea_entregas.id |
| `intentos_adicionales` | SMALLINT UNSIGNED | No | 0 |
| `autoriza_reenvio` | BOOLEAN | No | FALSE |
| `fecha_limite_autorizada` | DATETIME | Sí | NULL |
| `cierre_autorizado` | DATETIME | Sí | NULL |
| `motivo` | TEXT | No | Sin default |
| `autorizado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `autorizado_at` | DATETIME | No | Sin default |
| `revocado_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `revocado_at` | DATETIME | Sí | NULL |
| `motivo_revocacion` | TEXT | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c20_01`: `aula_tarea_entrega_id` → `aula_tarea_entregas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c20_02`: `autorizado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c20_03`: `revocado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c20_01` (aula_tarea_entrega_id, revocado_at).
- INDEX `ix_c20_02` (autorizado_at).
- INDEX `ix_fk_c20_02` (autorizado_por).
- INDEX `ix_fk_c20_03` (revocado_por).

**Reglas:** Exigir motivo y beneficio concreto. Intentos adicionales se suman si límite finito; fecha favorable vigente, consistente con cierre efectivo y cierre aula. Revocación con actor/fecha/motivo, prospectiva. Prórroga explícita puede ampliar plazo ordinario. No revivir permisos de matrícula.

### 22. `aula_tarea_historial_puntuaciones`
Modelo: `AulaTareaHistorialPuntuacion`; migración: `create_aula_tarea_historial_puntuaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_tarea_entrega_version_id` | BIGINT UNSIGNED | No | FK → aula_tarea_entrega_versiones.id |
| `puntos_anteriores` | DECIMAL(10,2) | Sí | NULL |
| `puntos_nuevos` | DECIMAL(10,2) | Sí | NULL |
| `retroalimentacion_anterior` | TEXT | Sí | NULL |
| `retroalimentacion_nueva` | TEXT | Sí | NULL |
| `motivo` | TEXT | No | Sin default |
| `cambiado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `cambiado_at` | DATETIME | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c21_01`: `aula_tarea_entrega_version_id` → `aula_tarea_entrega_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c21_02`: `cambiado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c21_01` (aula_tarea_entrega_version_id, cambiado_at).
- INDEX `ix_fk_c21_02` (cambiado_por).

**Reglas:** Solo agregar; motivo obligatorio. Correcciones de puntuación/retroalimentación por intento en transacción incluso si consolidada no cambia.


## Continuidad de entregas y revisión · 16.13.A

ObtenerAsignacionesCampusService alimenta ambos listados. DisponibilidadEntrega aplica condiciones individuales, apertura, cierre, modalidades, intentos y reenvío en consulta y bajo bloqueo al guardar. Los enlaces y adjuntos se resuelven desde la versión en borrador. Al reemplazar, se verifica tras la confirmación de la transacción si el archivo anterior quedó huérfano.

El detalle docente admite pendientes=1 y version con el identificador de una versión enviada de esa tarea. Tras la revisión se mantiene visible el intento seleccionado, identificado con su nuevo estado. Al volver a aplicar el filtro se muestran solo los pendientes.
