# Campus EDMA — calendario, reportes y exportaciones

Actualizado: 21 de diciembre de 2026.

## Calendario derivado

ObtenerCalendarioCampusService reutiliza las asignaciones autorizadas por usuario y solicitud. El mes y la agenda muestran tareas (fecha límite) y evaluaciones de tipo Examen o Quiz (cierre). Si falta esa fecha se usa la apertura. Se aplican prórrogas y excepciones individuales en America/Tegucigalpa. El estudiante solo ve contenido y secciones publicados. El docente conserva sus borradores para planificación.

Los filtros por aula y tipo afectan al calendario y su agenda. Los indicadores del menú consideran todas las aulas autorizadas y se ocultan cuando están vacíos. Calendario señala eventos en los próximos 60 días. Asignaciones cuenta actividades disponibles que requieren acción del estudiante o, para docentes, entregas e intentos pendientes de revisión. La asistencia conserva sus registros y reportes. El horario habitual se consulta en el Portal, en Mis grupos o Mi matrícula según el rol.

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

## 16.15 · 29 de diciembre de 2026

- 16.15. En Reportes, el docente puede descargar calificaciones internas y asistencia en Excel y PDF. Se conserva el CSV autorizado. La asistencia se filtra por fecha local de inicio, con extremos inclusivos. Los totales por matrícula solo consideran sesiones registradas. Tardanzas y ausencias justificadas están incluidas respectivamente en asistencias y ausencias. Las calificaciones internas no se trasladan al registro oficial.

La generación privada requiere Composer con Dompdf y la extensión PHP zip. El PDF repite encabezados y el XLSX utiliza cadenas explícitas para textos y celdas numéricas para puntajes y conteos. No se publican los documentos.
