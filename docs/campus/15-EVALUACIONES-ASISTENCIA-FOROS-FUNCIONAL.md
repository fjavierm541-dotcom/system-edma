# Campus EDMA — evaluaciones, asistencia y foros funcionales

Actualizado: 21 de diciembre de 2026.

## Evaluaciones

El docente asignado administra evaluaciones dentro de una sección del aula. La publicación exige al menos una pregunta y que la suma de puntos coincida con la actividad; al publicar se congelan las versiones utilizadas. Se admiten selección única, múltiple, verdadero/falso, respuesta corta y respuesta abierta. Las objetivas se califican en servidor y las abiertas quedan pendientes de revisión.

El inicio del intento bloquea evaluación y matrícula, reutiliza el único intento activo y persiste el orden aleatorio. `vence_at` es la autoridad del temporizador y toma el menor límite aplicable entre duración, cierre autorizado, cierre de evaluación, fin del grupo y acceso del aula. Cada guardado valida matrícula, pertenencia, estado, tiempo y `revision_respuesta`; el cierre por tiempo se confirma en una transacción independiente del mensaje de validación.

La consolidación usa mejor, primero, último o promedio y escribe exclusivamente `aula_calificaciones` con origen `evaluacion`. Los resultados respetan `inmediato`, `despues_cierre` o `manual`. No se envían claves de respuesta al navegador ni se sincroniza con la calificación oficial.

### Experiencia de evaluación

La pantalla previa informa instrucciones, preguntas, puntos, duración, intentos usados y disponibles, disponibilidad y cierre. Consultarla no crea un intento; el temporizador comienza únicamente mediante la acción explícita de iniciar.

Durante el intento se presenta una pregunta a la vez, con progreso, conteo respondido/pendiente, navegación libre o secuencial según configuración, temporizador fijo y avisos a cinco y un minuto. El guardado asíncrono informa estados reales y conserva `revision_respuesta`; el servidor continúa siendo la autoridad de tiempo, orden y concurrencia. La entrega voluntaria usa un modal y guarda primero los cambios actuales. Al vencer se envía el intento al endpoint servidor.

La confirmación posterior distingue intento entregado, revisión docente pendiente y resultado pendiente de publicación. Solo muestra puntos cuando el intento está totalmente revisado y el modo de resultados lo permite. La vista docente identifica respuestas correctas únicamente en contexto autorizado, organiza intentos y revisiones manuales y no modifica preguntas congeladas.

## Asistencia

Solo el docente vigente puede crear y registrar sesiones en aulas activas. La creación bloquea el aula, impide solapamientos y genera una vez el listado de matrículas activas en la fecha, reconstruyendo grupo y estado con `historial_cambios_grupo_matriculas` e `historial_estado_matriculas`. La restricción única evita duplicados.

Los estados son `pendiente`, `presente`, `ausente`, `tardanza` y `ausente_justificada`. La justificación requiere observación; cada cambio conserva antes/después, motivo, actor y fecha. Una sesión solo queda registrada sin pendientes. El estudiante ve exclusivamente su registro y un resumen de sesiones registradas; no se crean notas automáticas.

## Foros

El docente crea el foro como contenido borrador y controla su publicación. Docentes y estudiantes autorizados participan solo mientras el aula esté activa, el contenido publicado y las fechas abiertas. Las respuestas admiten un único nivel y el padre debe ser un tema del mismo foro.

El autor puede editar o retirar su participación; el docente puede ocultar o restaurar con motivo. El historial es aditivo y el texto original no se reemplaza durante la moderación. La entrada elimina etiquetas HTML y la vista usa escape Blade.

## Rutas principales

- `/campus-edma/aulas/{aula}/evaluaciones`
- `/campus-edma/aulas/{aula}/asistencia`
- `/campus-edma/aulas/{aula}/foros`

Todas permanecen bajo guard `campus`, cambio de contraseña completado, rol Docente/Estudiante y `AulaVirtualPolicy`.

## Validación y datos de demostración

Las pruebas focalizadas se ejecutan en `system_edma_testing`, con verificación de `SELECT DATABASE()`, `CURRENT_USER()`, FK activas, denegación sobre `system_edma` y transacciones revertidas. En `system_edma` se prepararon datos persistentes e idempotentes: evaluaciones `[P09]`, sesiones `[P10]` y foros `[P11]` en las aulas 1 y 2. El aula 1 incorpora la evaluación 3, `[PRUEBA UX E] English Quiz - Everyday Communication`, con tres preguntas objetivas, 15 minutos, dos intentos y sin intentos históricos al crearla.

Pendientes seguros: editor de estímulos compartidos y opciones multimedia, edición versionada de preguntas publicadas y sesiones derivadas automáticamente del horario.

## Corrección de renderizado del 21 de diciembre de 2026

Se corrigieron dos cierres `@endif` que Blade no compilaba al estar unidos directamente a texto en el listado de asistencia y el detalle del foro. La regresión cubre solicitudes HTTP completas para listados, detalles, registro de asistencia, temas, respuestas y participación desde Docente y Estudiante, conservando las políticas y el aislamiento por aula.

## Constructor visual de evaluaciones (16.6)

La ruta `campus.aulas.evaluaciones.crear` abre una pantalla docente para editar configuración y preguntas. La edición de borradores usa tarjetas de selección única, múltiple, verdadero/falso, respuesta corta (automática o manual) y respuesta larga (manual). El total de puntos se calcula en servidor a partir de las preguntas; los controles permiten duplicar, eliminar y cambiar el orden antes de guardar. El guardado conjunto utiliza una transacción y una revisión del borrador. Se conservan las versiones de banco existentes y se crea una nueva versión cuando cambia la definición. Al eliminar una pregunta se retira únicamente su vínculo con el borrador. La publicación confirma el congelamiento y comprueba la revisión guardada. Los exámenes congelados y los intentos conservan sus flujos existentes.

## Multimedia y respuestas por archivo (16.7)

El constructor permite adjuntar, previsualizar, sustituir y retirar imágenes, audios, videos y documentos de apoyo por pregunta. Cada modificación del conjunto de adjuntos crea una versión nueva y mantiene los archivos de versiones anteriores. Las cargas pasan por el servicio privado existente, con validación de extensión, MIME y tamaño. La reproducción usa respuestas binarias con soporte de rangos HTTP y caché privada sin almacenamiento. Las rutas de apoyo exigen el vínculo exacto con la versión o estímulo y, para estudiantes, un intento propio activo dentro de su plazo y posición secuencial cuando corresponda. Los estímulos compartidos ya vinculados se pueden consultar en el intento; su editor específico queda pendiente.

La modalidad `entrega_archivo` permite adjuntar documentos, imágenes, videos y grabaciones de audio como respuesta. La evidencia se guarda mediante la revisión optimista de la respuesta dentro de la transacción, permanece vinculada al intento y requiere revisión manual. El docente autorizado consulta la evidencia luego de la entrega. La matrícula histórica se conserva en la consulta docente. No se publican rutas del disco ni hashes de archivos.

## 16.8 — Excepciones individuales de evaluaciones

El docente puede crear, consultar, sustituir y retirar autorizaciones por matrícula desde el borrador guardado o el detalle de la evaluación. Los minutos e intentos vigentes se suman y la disponibilidad toma las fechas más favorables dentro de los límites del aula. La autorización requiere un beneficio concreto y motivo. Los cambios conservan la auditoría por revocación y nueva autorización; se aplican a nuevos intentos y nunca recalculan `vence_at` de intentos iniciados. Si un intento vence y el nuevo inicio se rechaza, su finalización por tiempo permanece confirmada. Asignaciones y Calendario muestran las fechas efectivas de la matrícula. La reposición sobre la misma evaluación usa intentos adicionales y fechas especiales mientras las claves permanezcan protegidas. Una evaluación distinta publicada exclusivamente para una matrícula requiere un mecanismo de destinatarios que el esquema actual no contempla.

## 16.12 — Terminología (22-12-2026)

Las interfaces utilizan Evaluaciones como nombre general del módulo y Crear evaluación para la acción correspondiente; Examen y Quiz identifican los tipos individuales. El listado, el acceso desde Asignaciones y el encabezado de creación están actualizados. Se mantienen los valores internos, las rutas y el comportamiento del constructor y de los intentos.
