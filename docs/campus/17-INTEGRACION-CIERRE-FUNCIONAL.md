# Campus EDMA — integración y cierre funcional

Actualizado: 21 de diciembre de 2026.

## Accesos e independencia

La página institucional conserva `/campus` como información pública. El Portal se abre mediante la ruta nombrada `login` y el Campus mediante `campus.login`. Los portales Docente y Estudiante ofrecen un enlace explícito al login del Campus; el menú del Campus enlaza `portal.inicio`.

Estos enlaces no transfieren autenticación. Portal continúa usando el guard `web` y Campus el guard `campus`; comparten `users.password` y `users.debe_cambiar_password`, pero mantienen autenticaciones activas independientes.

## Integración interna

`/campus-edma/asignaciones` consolida tareas y evaluaciones de todas las aulas autorizadas y permite filtrar por aula, tipo y título. Un filtro de aula no autorizada responde 403. Estudiantes reciben únicamente contenido y secciones publicados; docentes pueden consultar sus borradores para administrarlos desde su aula.

El Inicio docente incorpora hasta cuatro entregas enviadas pendientes de revisión y anuncios publicados recientes. El Inicio estudiante incorpora hasta cuatro próximas asignaciones publicadas y anuncios publicados recientes. Todas las consultas parten de asignaciones docentes o matrículas autorizadas y precargan las relaciones utilizadas por las vistas.

## Scheduler operativo

La aplicación usa la zona `America/Tegucigalpa` y tiene estas tareas registradas:

- `edma:bloquear-calificaciones`, cada hora;
- `campus:sincronizar-aulas`, diariamente a las 00:15 y sin solapamiento.

En producción debe configurarse un único disparador del scheduler cada minuto desde la raíz del proyecto:

```cron
* * * * * cd /ruta/system-edma && php artisan schedule:run >> /dev/null 2>&1
```

En Windows, crear una tarea cada minuto con el directorio del proyecto como carpeta de inicio y ejecutar `php artisan schedule:run`. Para desarrollo supervisado puede usarse `php artisan schedule:work`; no deben ejecutarse simultáneamente varios disparadores.

## Validación de cierre

La validación automatizada se ejecuta exclusivamente contra `system_edma_testing`, con la cuenta restringida `edma_testing`, transacciones reversibles y comprobación de denegación sobre `system_edma`. Incluye integración pública, sesiones independientes, autorización por aula, H04, archivos privados H05, tareas, evaluaciones, calificaciones internas, asistencia, foros, calendario, reportes y CSV seguro.

Resultado final: 29 pruebas aprobadas, 1,624 aserciones y cero errores.

No se modificó el esquema ni se incorporaron migraciones, seeders o sincronización con calificaciones oficiales.

## Optimización 16.2–16.5 y escenario de presentación

Las tarjetas de aula de Inicio y Mis aulas comparten portadas locales por segmento (`program-kids.jpg` y `program-adults.jpg`) y una alternativa institucional sin imagen externa. Asignaciones presenta etiquetas derivadas de publicación, disponibilidad, vencimiento, entrega, revisión y calificación; estas etiquetas no crean ni modifican estados en base de datos.

En `system_edma`, las aulas 1 y 2 disponen de datos persistentes identificados con `[PRUEBA 16]`: cuatro materiales de texto, dos anuncios, tres tareas, dos foros con conversaciones y dos sesiones de asistencia registradas. El aula 1 incluye una entrega pendiente de revisión de la matrícula `EDMA-MAT-2026-00001` y una entrega calificada con retroalimentación de `EDMA-MAT-2026-00002`. Las evaluaciones publicadas ID 1, 2 y 3 mantienen cero intentos y quedan disponibles para la demostración.
