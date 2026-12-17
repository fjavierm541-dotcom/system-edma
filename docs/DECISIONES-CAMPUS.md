# Registro técnico de decisiones Campus EDMA
Esta es la síntesis de decisiones del Campus aprobadas en las conversaciones de diseño y 07 - Registro de Decisiones. No pretende sustituir el registro completo de todo el sistema. Incorporar nuevas decisiones por fecha sin borrar las anteriores. Si una cuestión no está aprobada, señalarla como propuesta. Estado inicial: diseño aprobado; implementación pendiente.

## 16 de diciembre de 2026 — decisiones funcionales
1. Aula por grupo; creación tras período de matrícula cuando existen matrículas activas, con creación anticipada administrativa para preparación; automática e idempotente. Activa al comenzar; cerrada al finalizar; consulta estudiantil temporal solo lectura y archivo posterior configurable por período (30 días iniciales).
2. Organización libre por secciones, contenidos borrador/publicado, orden y copia selectiva de recursos autorizados a otras aulas, sin copiar evidencias ni estudiantes.
3. Recursos documento, imágenes, texto, enlace, audio y video corto. Priorizar audio directo de idiomas, recomendar enlaces para videos. Límites de archivos configurables, privados. Anuncios con publicación programada, fijado y adjuntos; sin comentarios ni lectura confirmada.
4. Tareas con modalidades múltiples, archivos/texto/enlace/presencial, fechas y cierre, entregas tardías configurables sin descuento automático, intentos y reenvíos, correcciones y versiones, prórrogas individuales. Prácticas sin puntos permitidas.
5. Motor común de exámenes/quices/pruebas; tipos objetivos y abiertos, banco por aula, multimedia, duración opcional, intentos y calificación automática/manual, aleatoriedad persistente, autosave, recuperación, publicación de resultados, correcciones auditadas y excepciones. Sin vigilancia avanzada.
6. Libro de calificaciones independiente de nota oficial; acumulación de puntos y bloques/parciales opcionales; cero != pendiente, exoneración separada. No indicador adicional de rendimiento. Docente define método, con uno o varios parciales y su promedio cuando corresponda. No ponderaciones automáticas iniciales.
7. Asistencia sin nota, docente y Administración, sesiones y observación opcional, sin adjuntos ni consulta estudiantil, tardanza cuenta presencia y ausencia justificada sigue siendo ausencia. Reporte descargable.
8. Calendario derivado de clases, tareas, evaluaciones y actividades manuales, categoría Otros; no tabla independiente, no feriados ni reuniones.
9. Foros textuales, un nivel de respuestas, moderación docente, recursos docentes en instrucciones, sin calificación automática. Actividad manual separada si docente desea evaluar participación.
10. Intentos, evidencias y calificaciones históricas permanecen en aula origen ante cambio de grupo; no traslado ni acceso normal al aula anterior.
11. Seguridad servidor, archivos privados, controles de permiso por contexto, historial, respaldo, sin borrar evidencias.

## 17 de diciembre de 2026 — diseño y ampliaciones
- 7 bloques A..G, 42 tablas nuevas y 43 migraciones incrementales (una columna sobre período existente). No alterar migraciones históricas ni borrar datos actuales.
- dias_acceso_post_cierre SMALLINT UNSIGNED NOT NULL DEFAULT 30 en periodos_academicos.
- Centralizar metadatos de archivos en aula_archivos, vínculos concretos mediante FK.
- Origen del libro: manual, tarea, evaluacion, ajuste_manual. No sustituir silenciosamente ajustes manuales. Publicación y rectificación con historial.
- Tareas: conservar fecha límite aplicada a envío, intentos y puntuaciones individuales, entregas múltiples de enlaces, excepciones con revocación, corrección de puntajes con historial. Combinación digital/presencial; no evidencias ficticias. Método mejor/primero/ultimo/promedio.
- Banco de preguntas versionado, congelar versión al publicar y estructura evaluación desde primer intento. Opciones multimedia y estímulos compartidos. Pregunta respuesta corta comparada con variantes admitidas; docente corrige errores de evaluación automática y puede puntuar parcialmente.
- El docente distribuye puntos libremente, incluso examen único de 100 puntos; modo entrega_archivo (instrucciones, temporizador general opcional y carga de archivo revisada manualmente) independiente o combinado.
- **Corrección explícita:** no implementar temporizador por pregunta; solo temporizador general. No campos de inicio/vencimiento/cierre de pregunta ni duracion_segundos en pregunta. Contador visible, envío automático al vencer. Ampliación de tiempo antes de iniciar intento. Conservar lo guardado en servidor ante desconexión.
- Reporte final docente con actividades, notas vigentes y resultado por parcial/bloque, promedio general cuando corresponde; si mezcla sin parcial con parciales, mostrar separado. Sin tabla de reportes, no modificar nota oficial.
- Sesiones automáticas desde horario, recuperación, cancelación con motivo, asistencia histórica y auditoría. Foro: edición/retiro de autor, moderación y conservación histórica.
- Revisión técnica aprobada: claves e índices de nombres breves y explícitos; transacciones, validar pertenencia histórica; archivos inmutables compartidos; distinguir cero/pendiente/exonerada; excluir exoneradas del denominador; revisión de respuesta INT UNSIGNED NOT NULL DEFAULT 0 en aula_evaluacion_intento_preguntas; fechas coherentes con zona de proyecto y cierre inclusivo de último día. No migraciones destructivas ni ejecución sin respaldo/autorización.
- Pruebas reales de esquema y reglas aún pendientes; el respaldo SQL no es conexión a la base local.

## Nota de documentación (no es cambio de alcance)
La enumeración exacta del diccionario da 17 columnas en aula_evaluaciones y 12 en aula_pregunta_versiones, no 16 y 11 como se escribió en el recuento anterior. Con entrega_archivo y revision_respuesta, E tiene 144 columnas, no 142. Totales: 417 columnas en 42 nuevas tablas (más una en período existente), 90 FK nuevas. No se agregó ningún campo por corregir este conteo. Los tamaños de texto/fechas no especificados en los primeros borradores se concretaron en el diccionario coherentemente; los nombres de índices se proponen como alias cortos, con índices de cobertura FK y los compuestos acordados. Revisar diferencias con repo real antes de aplicar. No convertir supuestos de documentación en decisión funcional.

## 17 de diciembre de 2026 — redondeo de la calificación final oficial

- Al registrar la calificación final oficial, Laravel debe redondear al entero más próximo con `round($nota, 0, PHP_ROUND_HALF_UP)` (80.49 → 80 y 80.50 → 81). Se conserva `calificaciones_finales.nota_final` como `DECIMAL(5,2)` y cada actividad del Campus conserva su precisión. La actualización del módulo oficial queda pendiente.
