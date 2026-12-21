# Campus EDMA — calendario, reportes y exportaciones

Actualizado: 21 de diciembre de 2026.

## Calendario derivado

`ObtenerCalendarioCampusService` obtiene primero las aulas autorizadas por asignación docente o matrícula vigente. A partir de ellas proyecta eventos sin crear registros adicionales:

- tarea: `fecha_limite`, o `disponible_desde` cuando no existe límite;
- evaluación: `cierre_at`, o `disponible_desde` cuando no existe cierre;
- sesión: `inicio_at`, excluyendo canceladas.

El estudiante solo recibe tareas/evaluaciones con contenido y sección publicados. Las sesiones requieren que el listado histórico contenga una matrícula propia autorizada. El docente puede consultar sus borradores para planificación. La vista ofrece mes, próximos eventos, filtros por aula y tipo, y enlaces a la ruta protegida correspondiente. La zona horaria efectiva es `America/Tegucigalpa`.

Ruta principal: `/campus-edma/calendario`.

## Reportes por aula

`ConstruirReporteCampusService` produce estructuras tabulares para:

1. calificaciones internas con actividad, bloque, estado, puntos y publicación;
2. asistencia por matrícula y sesión;
3. tareas por estudiante, incluida la ausencia de entrega;
4. intentos y resultados de evaluaciones.

La ruta exige `AulaVirtualPolicy::view`. El docente obtiene matrículas del grupo, incluidas relaciones históricas previamente autorizadas con `withTrashed()`; el estudiante queda fijado a su matrícula activa/finalizada. Para estudiantes, las calificaciones requieren publicación y los resultados requieren modo de liberación satisfecho y revisión completa.

Rutas:

- `/campus-edma/aulas/{aula}/reportes`
- `/campus-edma/aulas/{aula}/reportes/{tipo}.csv`

## CSV seguro

`ExportarCsvSeguroCampusService` genera UTF-8 con BOM, separador `;`, encabezado `text/csv`, `no-store` y `nosniff`. Los valores cuyo primer contenido significativo sea `=`, `+`, `-` o `@`, además de tabulación o retorno inicial, reciben un apóstrofo para impedir interpretación como fórmula en Excel.

No se exportan archivos, rutas privadas, claves de respuesta ni metadatos H05. Las consultas no leen ni modifican `calificaciones_finales` y no calculan un promedio porcentual global.

## Validación

Las pruebas focalizadas usan exclusivamente `system_edma_testing`, validan previamente base, usuario MySQL, FK y denegación sobre `system_edma`, y revierten todos los datos ficticios mediante transacciones. Se cubren visibilidad docente/estudiante, borradores, filtros, aulas ajenas, los cuatro reportes y neutralización CSV.
