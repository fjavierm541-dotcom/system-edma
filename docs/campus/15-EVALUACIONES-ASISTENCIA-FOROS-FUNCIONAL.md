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

Pendientes seguros: modalidad de pregunta con archivo y estímulos privados, excepciones desde interfaz, edición versionada de preguntas publicadas y sesiones derivadas automáticamente del horario.
