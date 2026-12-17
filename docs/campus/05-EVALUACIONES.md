# Bloque E — Exámenes y quices

Estado: diseño aprobado al 17-12-2026; implementación y pruebas pendientes. 15 tablas; 144 columnas.

Un motor para exámenes, quices, pruebas, reposiciones, recuperaciones y otros. Tipos: selección única, múltiple, verdadero/falso, respuesta corta, abierta, entrega_archivo. El docente elige cantidad de preguntas y puntuaciones (inclusive una evaluación de 100 puntos). Examen exclusivamente de archivo: una pregunta entrega_archivo de calificación manual con puntos e instrucciones; puede combinarse con otras. Banco por aula, versiones congeladas, estímulos compartidos de reading/listening, opciones multimedia. Solo temporizador GENERAL opcional; mostrar contador y finalizar en servidor al vencer; no reiniciar tras recarga. Ningún campo ni tiempo por pregunta. Preguntas/opciones pueden barajarse y guardarse su orden por intento; sin muestreo aleatorio inicial. Navegación libre o secuencial; en esta última persistir orden_actual y no retroceder. Iniciar intento consume; solo un activo. Autosave con revision_respuesta, los datos no guardados en servidor no se recuperan. Evaluación automática objetiva y corta según respuestas aceptadas; múltiple coincidencia exacta, sin penalización automática. Docente asigna manual o rectifica (typos/puntuación parcial), conservar automático original. Resultados inmediatos, después de cierre efectivo (incluye prórrogas; sin fecha, cierre aula) o liberación manual. Nunca enviar claves mientras exista posibilidad de un nuevo intento; si ya se divulgaron, reposición distinta. Reporte consolidado según Bloque C. No proctoring avanzado. Ninguna acción de cierre, edición ni corrección debe alterar nota oficial. No congelar incorrectamente los plazos individuales ya otorgados.

## Diccionario y relaciones

### 23. `aula_evaluaciones`
Modelo: `AulaEvaluacion`; migración: `create_aula_evaluaciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_actividad_id` | BIGINT UNSIGNED | No | FK → aula_actividades.id |
| `disponible_desde` | DATETIME | Sí | NULL |
| `cierre_at` | DATETIME | Sí | NULL |
| `duracion_minutos` | SMALLINT UNSIGNED | Sí | NULL |
| `intentos_maximos` | SMALLINT UNSIGNED | Sí | 1 |
| `metodo_calificacion_intentos` | VARCHAR(20) | No | mejor |
| `barajar_preguntas` | BOOLEAN | No | FALSE |
| `barajar_opciones` | BOOLEAN | No | FALSE |
| `navegacion` | VARCHAR(20) | No | libre |
| `modo_resultados` | VARCHAR(20) | No | despues_cierre |
| `resultados_liberados_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `resultados_liberados_at` | DATETIME | Sí | NULL |
| `mostrar_respuestas_correctas` | BOOLEAN | No | FALSE |
| `congelada_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c22_01`: `aula_actividad_id` → `aula_actividades.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c22_02`: `resultados_liberados_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c22_01` (aula_actividad_id).
- INDEX `ix_c22_01` (cierre_at).
- INDEX `ix_fk_c22_02` (resultados_liberados_por).

**Reglas:** Actividad tipo evaluacion. Duración NULL sin temporizador; positiva si informada; solo temporizador GENERAL. Intentos NULL ilimitado o >=1. Método mejor/primero/ultimo/promedio. Navegación libre/secuencial. Resultados inmediato/despues_cierre/manual: por intento totalmente calificado; liberación manual actor/fecha; libro de calificaciones tiene publicación independiente. No revelar claves mientras puedan realizarse intentos de la evaluación. Congelar definición académica al primer intento; cambios de fechas no retroactivos; respetar cierre aula.

### 24. `aula_preguntas`
Modelo: `AulaPregunta`; migración: `create_aula_preguntas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_virtual_id` | BIGINT UNSIGNED | No | FK → aulas_virtuales.id |
| `creado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `deleted_at` | TIMESTAMP | Sí | NULL; SoftDeletes |

**Claves, índices y restricciones**

- FK `fk_c23_01`: `aula_virtual_id` → `aulas_virtuales.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c23_02`: `creado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c23_01` (aula_virtual_id, deleted_at).
- INDEX `ix_fk_c23_02` (creado_por).

**Reglas:** Banco por aula, no institucional global; búsqueda por enunciado/tipo sin carpetas propias iniciales. Soft delete no altera evaluaciones previas. Copiar a otra aula crea identidad independiente.

### 25. `aula_pregunta_versiones`
Modelo: `AulaPreguntaVersion`; migración: `create_aula_pregunta_versiones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_pregunta_id` | BIGINT UNSIGNED | No | FK → aula_preguntas.id |
| `numero_version` | INT UNSIGNED | No | 1 |
| `tipo` | VARCHAR(30) | No | Sin default |
| `enunciado` | LONGTEXT | No | Sin default |
| `modo_calificacion` | VARCHAR(20) | No | automatica |
| `distingue_mayusculas` | BOOLEAN | No | FALSE |
| `url_externa` | VARCHAR(2048) | Sí | NULL |
| `creada_por` | BIGINT UNSIGNED | No | FK → users.id |
| `congelada_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c24_01`: `aula_pregunta_id` → `aula_preguntas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c24_02`: `creada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c24_01` (aula_pregunta_id, numero_version).
- INDEX `ix_fk_c24_02` (creada_por).

**Reglas:** Tipos seleccion_unica/seleccion_multiple/verdadero_falso/respuesta_corta/respuesta_abierta/entrega_archivo. Modo automatica/manual: objetiva automática; corta ambos; abierta y archivo manual. Case flag solo corta automática. La versión se congela cuando se usa en evaluación publicada, incluyendo archivos/opciones/respuestas correctas; modificaciones crean versión independiente. Puntos no aquí. Para examen de archivo único usar una pregunta entrega_archivo (enunciado puede remitir a instrucciones generales). Sin temporizadores por pregunta.

### 26. `aula_pregunta_opciones`
Modelo: `AulaPreguntaOpcion`; migración: `create_aula_pregunta_opciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_pregunta_version_id` | BIGINT UNSIGNED | No | FK → aula_pregunta_versiones.id |
| `texto` | TEXT | Sí | NULL |
| `archivo_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_archivos.id |
| `es_correcta` | BOOLEAN | No | FALSE |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c25_01`: `aula_pregunta_version_id` → `aula_pregunta_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c25_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c25_01` (aula_pregunta_version_id, orden).
- INDEX `ix_fk_c25_02` (archivo_id).

**Reglas:** Cada opción texto o archivo disponible o ambos; selección única >=2 y exactamente 1 correcta; múltiple >=2 y al menos 1 correcta; V/F exactamente 2, una correcta. Otros tipos sin opciones. No exponer es_correcta al cliente durante examen. Calificación múltiple por coincidencia exacta, corrección parcial manual permitida.

### 27. `aula_pregunta_respuestas_aceptadas`
Modelo: `AulaPreguntaRespuestaAceptada`; migración: `create_aula_pregunta_respuestas_aceptadas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_pregunta_version_id` | BIGINT UNSIGNED | No | FK → aula_pregunta_versiones.id |
| `respuesta` | VARCHAR(500) | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c26_01`: `aula_pregunta_version_id` → `aula_pregunta_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_fk_c26_01` (aula_pregunta_version_id).

**Reglas:** Solo respuesta_corta automática; al menos una antes de publicar. Normalizar trim y Unicode coherentemente; ignorar mayúsculas si está deshabilitado distingue_mayusculas. No quitar acentos, puntuación, palabras o errores ortográficos automáticamente. Validar duplicados con regla del evaluador, no depender de collation. Nunca enviar claves a estudiante antes de autorización.

### 28. `aula_pregunta_archivos`
Modelo: `AulaPreguntaArchivo`; migración: `create_aula_pregunta_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_pregunta_version_id` | BIGINT UNSIGNED | No | FK → aula_pregunta_versiones.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c27_01`: `aula_pregunta_version_id` → `aula_pregunta_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c27_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c27_01` (aula_pregunta_version_id, archivo_id).
- INDEX `ix_c27_01` (aula_pregunta_version_id, orden).
- INDEX `ix_fk_c27_02` (archivo_id).

**Reglas:** Adjuntos de recurso a la versión exacta; inmutables tras congelar. Archivos/audio/video/texto externo autorizado, no exponer rutas privadas.

### 29. `aula_evaluacion_estimulos`
Modelo: `AulaEvaluacionEstimulo`; migración: `create_aula_evaluacion_estimulos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_id` | BIGINT UNSIGNED | No | FK → aula_evaluaciones.id |
| `titulo` | VARCHAR(150) | Sí | NULL |
| `contenido_texto` | LONGTEXT | Sí | NULL |
| `url_externa` | VARCHAR(2048) | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c28_01`: `aula_evaluacion_id` → `aula_evaluaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_fk_c28_01` (aula_evaluacion_id).

**Reglas:** Lectura/audio/imagen/video compartido por varias preguntas. Exigir texto, enlace o archivo. Congelar junto con evaluación; presentar el estímulo de cada pregunta incluso al barajar. Sin límite de reproducciones inicial.

### 30. `aula_evaluacion_estimulo_archivos`
Modelo: `AulaEvaluacionEstimuloArchivo`; migración: `create_aula_evaluacion_estimulo_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_estimulo_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_estimulos.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c29_01`: `aula_evaluacion_estimulo_id` → `aula_evaluacion_estimulos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c29_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c29_01` (aula_evaluacion_estimulo_id, archivo_id).
- INDEX `ix_c29_01` (aula_evaluacion_estimulo_id, orden).
- INDEX `ix_fk_c29_02` (archivo_id).

**Reglas:** Reutilizar archivos disponibles; inmutables al congelar evaluación.

### 31. `aula_evaluacion_preguntas`
Modelo: `AulaEvaluacionPregunta`; migración: `create_aula_evaluacion_preguntas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_id` | BIGINT UNSIGNED | No | FK → aula_evaluaciones.id |
| `aula_pregunta_version_id` | BIGINT UNSIGNED | No | FK → aula_pregunta_versiones.id |
| `aula_evaluacion_estimulo_id` | BIGINT UNSIGNED | Sí | NULL; FK → aula_evaluacion_estimulos.id |
| `puntos_maximos` | DECIMAL(10,2) | No | Sin default |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c30_01`: `aula_evaluacion_id` → `aula_evaluaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c30_02`: `aula_pregunta_version_id` → `aula_pregunta_versiones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c30_03`: `aula_evaluacion_estimulo_id` → `aula_evaluacion_estimulos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c30_01` (aula_evaluacion_id, aula_pregunta_version_id).
- UNIQUE `uq_c30_02` (aula_evaluacion_id, orden).
- INDEX `ix_fk_c30_02` (aula_pregunta_version_id).
- INDEX `ix_fk_c30_03` (aula_evaluacion_estimulo_id).

**Reglas:** Al menos una pregunta, puntos >0. No repetir identidad de pregunta (aunque versiones distintas), banco de misma aula y estímulo de misma evaluación. Suma puntos = máximo de actividad calificable; práctica puede tener puntos internos. Congelar a primer intento. Sin muestreo aleatorio del banco, solo orden aleatorio. NO duración por pregunta.

### 32. `aula_evaluacion_intentos`
Modelo: `AulaEvaluacionIntento`; migración: `create_aula_evaluacion_intentos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_id` | BIGINT UNSIGNED | No | FK → aula_evaluaciones.id |
| `matricula_id` | BIGINT UNSIGNED | No | FK → matriculas.id |
| `numero_intento` | INT UNSIGNED | No | Sin default |
| `estado` | VARCHAR(20) | No | en_curso |
| `iniciado_at` | DATETIME | No | Sin default |
| `vence_at` | DATETIME | No | Sin default |
| `enviado_at` | DATETIME | Sí | NULL |
| `motivo_finalizacion` | VARCHAR(20) | Sí | NULL |
| `orden_actual` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c31_01`: `aula_evaluacion_id` → `aula_evaluaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c31_02`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c31_01` (aula_evaluacion_id, matricula_id, numero_intento).
- INDEX `ix_c31_01` (estado, vence_at).
- INDEX `ix_c31_02` (matricula_id, estado).

**Reglas:** Estado en_curso/enviado. Motivo manual/tiempo/cierre al enviar. Un intento activo por matrícula/evaluación bajo lock, iniciar consume. Vence_at efectivo mínimo entre tiempo individual si configurado, cierre evaluación aplicable y cierre previsto aula; sin duración seguir sujeto a cierres. Vence > iniciado. No reabrir enviado; vencimiento controlado servidor, scheduler y cada solicitud. Conservar orden_actual para secuencial. No duplicar total de intento.

### 33. `aula_evaluacion_intento_preguntas`
Modelo: `AulaEvaluacionIntentoPregunta`; migración: `create_aula_evaluacion_intento_preguntas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_intento_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_intentos.id |
| `aula_evaluacion_pregunta_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_preguntas.id |
| `orden` | INT UNSIGNED | No | Sin default |
| `respuesta_texto` | LONGTEXT | Sí | NULL |
| `respondida_at` | DATETIME | Sí | NULL |
| `guardada_at` | DATETIME | Sí | NULL |
| `revision_respuesta` | INT UNSIGNED | No | 0 |
| `puntos_automaticos` | DECIMAL(10,2) | Sí | NULL |
| `puntos_obtenidos` | DECIMAL(10,2) | Sí | NULL |
| `origen_puntuacion` | VARCHAR(20) | Sí | NULL |
| `retroalimentacion` | TEXT | Sí | NULL |
| `calificada_por` | BIGINT UNSIGNED | Sí | NULL; FK → users.id |
| `calificada_at` | DATETIME | Sí | NULL |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c32_01`: `aula_evaluacion_intento_id` → `aula_evaluacion_intentos.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c32_02`: `aula_evaluacion_pregunta_id` → `aula_evaluacion_preguntas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c32_03`: `calificada_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c32_01` (aula_evaluacion_intento_id, aula_evaluacion_pregunta_id).
- UNIQUE `uq_c32_02` (aula_evaluacion_intento_id, orden).
- INDEX `ix_fk_c32_02` (aula_evaluacion_pregunta_id).
- INDEX `ix_fk_c32_03` (calificada_por).

**Reglas:** Orden persistente por intento. Pregunta de misma evaluación. Revisión incremental para autosave (comparar revisión esperada y actualizar transaccionalmente; rechazar actualización obsoleta, devolver estado/revisión vigente). Respuesta original inmutable al finalizar; origen automatica/manual/ajuste_manual o NULL. Puntuación automática original inmutable, obtenida vigente 0..máximo; pendiente manual NULL. Sin respuesta al finalizar 0 revisable. Para archivos, evidencias en tabla específica; no fingir texto. NO iniciada_at, vence_at ni cerrada_at por pregunta.

### 34. `aula_evaluacion_intento_opciones`
Modelo: `AulaEvaluacionIntentoOpcion`; migración: `create_aula_evaluacion_intento_opciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_intento_pregunta_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_intento_preguntas.id |
| `aula_pregunta_opcion_id` | BIGINT UNSIGNED | No | FK → aula_pregunta_opciones.id |
| `orden` | INT UNSIGNED | No | Sin default |
| `seleccionada` | BOOLEAN | No | FALSE |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c33_01`: `aula_evaluacion_intento_pregunta_id` → `aula_evaluacion_intento_preguntas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c33_02`: `aula_pregunta_opcion_id` → `aula_pregunta_opciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c33_01` (aula_evaluacion_intento_pregunta_id, aula_pregunta_opcion_id).
- UNIQUE `uq_c33_02` (aula_evaluacion_intento_pregunta_id, orden).
- INDEX `ix_fk_c33_02` (aula_pregunta_opcion_id).

**Reglas:** Opciones de versión exacta; orden persistente. Única/VF máximo una seleccionada, múltiple varias; otros tipos sin opciones. Guardar en transacción con revisión de respuesta; no modificar tras finalizar.

### 35. `aula_evaluacion_excepciones`
Modelo: `AulaEvaluacionExcepcion`; migración: `create_aula_evaluacion_excepciones_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_id` | BIGINT UNSIGNED | No | FK → aula_evaluaciones.id |
| `matricula_id` | BIGINT UNSIGNED | No | FK → matriculas.id |
| `intentos_adicionales` | SMALLINT UNSIGNED | No | 0 |
| `minutos_adicionales` | SMALLINT UNSIGNED | No | 0 |
| `disponible_desde_autorizado` | DATETIME | Sí | NULL |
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

- FK `fk_c34_01`: `aula_evaluacion_id` → `aula_evaluaciones.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c34_02`: `matricula_id` → `matriculas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c34_03`: `autorizado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c34_04`: `revocado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c34_01` (aula_evaluacion_id, matricula_id, revocado_at).
- INDEX `ix_fk_c34_02` (matricula_id).
- INDEX `ix_fk_c34_03` (autorizado_por).
- INDEX `ix_fk_c34_04` (revocado_por).

**Reglas:** Beneficio concreto y motivo obligatorio; minutos adicionales solo si temporizador configurado; se aplican antes de iniciar intento. Intentos/minutos vigentes acumulables, fechas amplían disponibilidad dentro del aula. Revocar no invalida intento iniciado legítimamente. No conceder intentos tras revelar claves; crear reposición.

### 36. `aula_evaluacion_historial_respuestas`
Modelo: `AulaEvaluacionHistorialRespuesta`; migración: `create_aula_evaluacion_historial_respuestas_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_intento_pregunta_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_intento_preguntas.id |
| `puntos_anteriores` | DECIMAL(10,2) | Sí | NULL |
| `puntos_nuevos` | DECIMAL(10,2) | Sí | NULL |
| `origen_anterior` | VARCHAR(20) | Sí | NULL |
| `origen_nuevo` | VARCHAR(20) | Sí | NULL |
| `retroalimentacion_anterior` | TEXT | Sí | NULL |
| `retroalimentacion_nueva` | TEXT | Sí | NULL |
| `motivo` | TEXT | No | Sin default |
| `cambiado_por` | BIGINT UNSIGNED | No | FK → users.id |
| `cambiado_at` | DATETIME | No | Sin default |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c35_01`: `aula_evaluacion_intento_pregunta_id` → `aula_evaluacion_intento_preguntas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c35_02`: `cambiado_por` → `users.id`; DELETE RESTRICT, UPDATE CASCADE.
- INDEX `ix_c35_01` (aula_evaluacion_intento_pregunta_id, cambiado_at).
- INDEX `ix_fk_c35_02` (cambiado_por).

**Reglas:** Solo agregar, motivo obligatorio para rectificación, conservar respuesta original y puntos_automaticos; registrar antes/después de corrección puntaje, origen, retroalimentación. Actualizar y auditar en misma transacción.

### 37. `aula_evaluacion_intento_archivos`
Modelo: `AulaEvaluacionIntentoArchivo`; migración: `create_aula_evaluacion_intento_archivos_table`.

| Columna | Tipo MySQL | NULL | Predeterminado / notas |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No | PK AUTO_INCREMENT |
| `aula_evaluacion_intento_pregunta_id` | BIGINT UNSIGNED | No | FK → aula_evaluacion_intento_preguntas.id |
| `archivo_id` | BIGINT UNSIGNED | No | FK → aula_archivos.id |
| `orden` | INT UNSIGNED | No | 1 |
| `created_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |
| `updated_at` | TIMESTAMP | Sí | NULL; Laravel timestamps() |

**Claves, índices y restricciones**

- FK `fk_c36_01`: `aula_evaluacion_intento_pregunta_id` → `aula_evaluacion_intento_preguntas.id`; DELETE RESTRICT, UPDATE CASCADE.
- FK `fk_c36_02`: `archivo_id` → `aula_archivos.id`; DELETE RESTRICT, UPDATE CASCADE.
- UNIQUE `uq_c36_01` (aula_evaluacion_intento_pregunta_id, archivo_id).
- INDEX `ix_c36_01` (aula_evaluacion_intento_pregunta_id, orden).
- INDEX `ix_fk_c36_02` (archivo_id).

**Reglas:** Solo tipo entrega_archivo y modo manual. Archivo válido, disponible, autorizado, vinculado antes de vencimiento; no modificar después de envío. Participa del control de revisión/respuestas y guardado servidor. Un examen puede contener una sola pregunta de este tipo con instrucciones y 100 puntos. No temporizador por pregunta.

