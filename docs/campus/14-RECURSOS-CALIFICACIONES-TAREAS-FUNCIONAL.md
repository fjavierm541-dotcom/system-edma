# Recursos, calificaciones y tareas — implementación funcional

**Estado:** implementado para revisión el 20-12-2026. Alcance: puntos 06, 07 y 08. No incluye exámenes, asistencia ni foros.

## Recursos y anuncios

- Los materiales pertenecen a una sección y utilizan `aula_contenidos` de tipo `material`. Se admiten documento/presentación, imagen, audio, video, enlace y texto conforme al tipo estructural aprobado.
- Los archivos se almacenan en el disco privado `local`, bajo rutas aleatorias `campus/{aula}/{contexto}/{uuid}.{extension}`. Se valida carga, extensión, MIME real y límite por categoría: documento 25 MB, imagen 10 MB, audio 20 MB y video 50 MB.
- H05 queda resuelto para materiales y evidencias de tareas: no existe ruta pública ni descarga genérica por `archivo_id`; la respuesta se autoriza a través del aula y del vínculo exacto, oculta la ruta interna y fuerza `nosniff`.
- Docentes autorizados crean, editan, publican u ocultan materiales y anuncios solamente en aulas en preparación o activas. Estudiantes ven únicamente secciones y contenidos publicados.

## Actividades y calificaciones

- Los bloques son opcionales, sin cantidad fija ni ponderación impuesta. Las actividades manuales calificables admiten puntos máximos libres.
- La calificación conserva pendiente, calificada, no entregada y exonerada. Cero es una puntuación válida; exonerada no tiene puntos y se excluye de puntos máximos aplicables.
- Cada registro, corrección, publicación o retiro de publicación agrega historial. Una corrección de nota publicada o un ajuste sobre tarea/evaluación exige motivo; el ajuste derivado usa `ajuste_manual` y no es sobrescrito por una consolidación posterior.
- El estudiante consulta exclusivamente su calificación publicada y retroalimentación. Los resultados por bloque son provisionales cuando existen pendientes. No se calcula ni impone rendimiento global.
- Ningún servicio consulta o modifica `calificaciones_finales`; la nota oficial permanece independiente.

## Tareas y entregas

- La tarea usa contenido `tarea`, actividad y subtipo transaccionalmente. Admite modalidades documento, imagen, audio, video, texto, enlace y presencial; una tarea puede combinar varias.
- Se validan disponibilidad, fecha límite, cierre, tardías, reenvío, método y máximo de intentos en servidor. Las excepciones activas existentes se consideran al resolver plazo, cierre, reenvío e intentos adicionales.
- Solo el borrador puede recibir texto, enlaces o archivos. Confirmar genera un intento enviado, congela `fecha_limite_aplicada` y conserva las evidencias.
- El docente revisa, califica y retroalimenta intentos, o devuelve para corrección cuando quedan intentos autorizados. Cada corrección agrega historial.
- La consolidación respeta mejor/primero/último/promedio, actualiza el libro con origen `tarea`, preserva ajustes manuales y nunca publica la nota automáticamente.

## Estados y autorización

- Creación y edición: aula `preparacion` o `activa`, docente asignado vigente.
- Entrega estudiantil: aula `activa`, matrícula autorizada, contenido/sección publicados y ventana vigente.
- Revisión docente: aula `activa` o `cerrada`.
- Aula `archivada`: consulta histórica H04 autorizada, sin mutaciones.
- La pertenencia se verifica en cada encadenamiento aula → sección/contenido/actividad/tarea/entrega/archivo; conocer IDs no concede acceso.

## Escenario persistente P06–P08

Se agregaron mediante los servicios funcionales, sin modificar datos históricos:

- Aula 1 / Grupo A: material P06 contenido ID 1, anuncio ID 1, bloque P07 ID 1, actividad P07 contenido ID 2 y tarea P08 contenido ID 3.
- Aula 2 / Grupo B: material P06 contenido ID 4, anuncio ID 2, bloque P07 ID 2, actividad P07 contenido ID 5 y tarea P08 contenido ID 6.

Todos los títulos comienzan con `PRUEBA P06`, `PRUEBA P07` o `PRUEBA P08`. No se crearon calificaciones ni entregas persistentes para estudiantes.

## Límites deliberados

- No se habilitaron evaluaciones, asistencia ni foros.
- Los anuncios de esta entrega no adjuntan archivos ni se programan desde la interfaz; conservan el contrato de borrador/publicado solicitado.
- La interfaz respeta excepciones de tarea ya registradas, pero su administración especializada queda fuera de los controles esenciales solicitados en esta entrega acelerada.

## 16.8 — Excepciones individuales de tareas

La administración docente se integra en el detalle de cada tarea. La matrícula autorizada puede recibir intentos adicionales acumulables, reenvío voluntario, ampliación de fecha límite y cierre especial para entregas tardías, dentro del cierre del aula. El acto de editar revoca la autorización anterior con motivo y registra una nueva; retirar conserva actor, fecha y motivo. La fecha límite aplicada a envíos anteriores permanece inmutable. La matrícula histórica vinculada puede consultarse por el docente autorizado en modo de solo lectura. El estudiante ve exclusivamente las condiciones efectivas propias y las fechas individualizadas de Asignaciones y Calendario.
