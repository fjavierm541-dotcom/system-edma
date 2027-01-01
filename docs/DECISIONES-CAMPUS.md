# Registro técnico de decisiones Campus EDMA
Esta es la síntesis de decisiones del Campus aprobadas en las conversaciones de diseño y 07 - Registro de Decisiones. No pretende sustituir el registro completo de todo el sistema. Incorporar nuevas decisiones por fecha sin borrar las anteriores. Si una cuestión no está aprobada, señalarla como propuesta. Estado inicial: diseño aprobado; implementación pendiente.

## 16 de diciembre de 2026 — decisiones funcionales
1. Aula por grupo; creación automática e idempotente desde la asignación docente autorizada, incluso sin matrícula, o tras el período de matrícula cuando existen matrículas activas. Creación anticipada administrativa excepcional. Activa al comenzar el grupo una vez cerrado el plazo de matrícula y con matrícula activa; cerrada al finalizar; consulta estudiantil temporal solo lectura y archivo posterior configurable por período (30 días iniciales). Ajuste aprobado el 21-12-2026.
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

## 19 de diciembre de 2026 — cierre de la implementación estructural

- Los siete bloques A–G (infraestructura, recursos, calificaciones, tareas, evaluaciones, asistencia y foros) quedaron implementados y validados estructuralmente en `system_edma` y `system_edma_testing`, con MySQL 8.0.30. La auditoría confirmó coincidencia con el diccionario aprobado y ausencia de migraciones pendientes.
- Inventario al cierre en cada base: 82 tablas totales, incluida `migrations`, y 86 migraciones registradas. El Campus aporta 42 tablas, 43 migraciones incrementales, 417 columnas en las tablas nuevas y la columna adicional `periodos_academicos.dias_acceso_post_cierre`, 90 claves foráneas, 29 restricciones únicas adicionales a las PK, 88 índices secundarios no únicos y 66 restricciones CHECK activas.
- H01 corregido: `HistorialEstadoMatricula` representa su tabla y relaciones correctas; el historial de cambios de grupo permanece independiente. H02 corregido: el registro y la rectificación de calificaciones oficiales aplican `PHP_ROUND_HALF_UP` antes de determinar el resultado, conservando `DECIMAL(5,2)`, el historial y la precisión de las puntuaciones del Campus. H03 corregido: la cuenta MySQL exclusiva `edma_testing`, restringida a la base `system_edma_testing` y al host local, carece de permisos de acceso a `system_edma`, de privilegios globales efectivos y de GRANT OPTION. Sus credenciales permanecen en `.env.testing`, excluido de Git.
- Pruebas funcionales específicas de H01 y H02 aprobadas: 2 pruebas, 526 aserciones y cero errores. Archivo reutilizable: `tests/Feature/CampusCorreccionesH01H02Test.php`. Se ejecutaron sobre `system_edma_testing` con datos ficticios, transacciones revertidas y verificación de los recuentos preexistentes.
- H04 permanece como pendiente técnico obligatorio: implementar y probar consultas históricas autorizadas que requieran `withTrashed()`, preservando las restricciones de acceso por contexto. H05 permanece como pendiente técnico obligatorio: proteger los metadatos privados de archivos mediante recursos, respuestas controladas y políticas de autorización antes de exponer información del Campus.
- La implementación estructural está completada y aprobada. Los servicios, permisos, interfaces y reglas funcionales del Campus todavía requieren desarrollo y pruebas específicas; el cierre estructural no constituye aprobación funcional de dichos módulos.

## 20 de diciembre de 2026 — base visual y navegación

- Campus EDMA dispone de un layout Blade propio para Docente y Estudiante, visualmente independiente del Portal, pero reutiliza la sesión, autenticación, roles, identidad institucional, Bootstrap 5 y Bootstrap Icons existentes.
- La navegación base contiene Inicio, Mis aulas, Asignaciones y Calendario. En esta etapa son vistas provisionales sin consultas ni datos académicos; no habilitan módulos funcionales.
- El acceso inicial utiliza el prefijo autenticado `/campus-edma` porque `/campus` permanece reservado para la página pública institucional existente. El menú de usuario concentra Mi perfil, EDMA Portal y Cerrar sesión.
- Las rutas requieren autenticación, cambio de contraseña completado y rol Docente o Estudiante. La autorización contextual de aulas y recursos se implementará con cada módulo; no se considera resuelta por el rol general.

## 20 de diciembre de 2026 — corrección de autenticación independiente

- **Corrección explícita de la decisión anterior:** compartir usuarios, credenciales y proveedor de autenticación no implica compartir la autenticación activa. EDMA Portal usa el guard `web` y EDMA Campus usa el guard `campus`; ambos pueden mantener cuentas diferentes simultáneamente en el mismo navegador.
- El Campus posee login, logout, cambio obligatorio de contraseña, redirección pendiente y páginas de error propios. Una ruta Campus sin autenticación dirige únicamente a `campus.login`.
- El acceso Campus se limita inicialmente a usuarios activos con rol Docente o Estudiante. Un rol general no sustituye las futuras autorizaciones contextuales de aulas y recursos.
- Cerrar sesión en un entorno elimina únicamente el estado de su guard. La sesión y el token CSRF se rotan sin eliminar el estado autenticado del otro guard.
- EDMA Portal permanece como enlace explícito en el menú del Campus; el enlace no transfiere ni inicia autenticación.

## 20 de diciembre de 2026 — credenciales compartidas y sesiones previas

- Portal y Campus utilizan exclusivamente `users.password` y `users.debe_cambiar_password` como estado compartido de credenciales. No existe un indicador de cambio separado por entorno.
- Cambiar la contraseña temporal en cualquiera de los entornos actualiza la contraseña común y establece `debe_cambiar_password = false`; el otro entorno acepta la contraseña nueva y no vuelve a solicitar el cambio.
- El restablecimiento administrativo actualiza la contraseña común y establece `debe_cambiar_password = true`; ambos entornos reconocen nuevamente la obligación.
- Para evitar que una sesión autenticada con una contraseña anterior permanezca abierta, cada guard registra el hash vigente en su sesión. Ante una modificación o restablecimiento, se cierra únicamente el guard desactualizado en su siguiente solicitud. La sesión independiente del otro guard y sus datos no se eliminan.

## 20 de diciembre de 2026 — infraestructura funcional de aulas

- La creación automática se implementa de forma transaccional e idempotente por grupo después de concluir `fecha_fin_matricula`, con al menos una matrícula activa y sin crear prematuramente cuando la fecha no está configurada. Una restricción única y el bloqueo del grupo protegen solicitudes concurrentes.
- La sincronización contempla grupos preexistentes mediante comando programado diario y verificación limitada al contexto al abrir Mis aulas. Cada aula nueva contiene la sección publicada Información general.
- El ciclo de vida se deriva de las fechas del grupo y la ventana `dias_acceso_post_cierre`, con transiciones monotónicas preparación → activa → cerrada → archivada.
- Docentes vigentes acceden por asignación activa; estudiantes por matrícula actual activa/finalizada y estado visible del aula. Cambios de grupo, retiros y reasignaciones modifican el acceso sin trasladar evidencias.
- H04 queda implementado para infraestructura: `withTrashed()` se limita a relaciones históricas previamente autorizadas. Una asignación docente histórica permite consulta solo de aula archivada; no concede gestión, no autoriza docentes ajenos y no restaura al estudiante acceso a un grupo anterior.
- H05 permanece pendiente y no se exponen archivos ni sus metadatos.

## 20 de diciembre de 2026 — inicio del Campus Docente

- La ruta de Inicio del Campus presenta un dashboard funcional solo al rol Docente; el Inicio del Estudiante permanece provisional hasta su etapa autorizada.
- Los indicadores docentes se calculan exclusivamente sobre asignaciones activas autorizadas: aulas en estado activa y estudiantes distintos con matrícula activa en dichas aulas. No se incorporan indicadores de módulos posteriores.
- Inicio muestra hasta cuatro aulas, priorizando las activas, y reutiliza la misma tarjeta institucional de Mis aulas. El acceso completo continúa en `campus.aulas` y cada detalle conserva su autorización por política.
- La preparación persistente solicitada para Shelsy se detuvo porque su único pago aprobado pertenece a un período cuya matrícula terminó el 08-09-2026. Se mantiene la regla de coincidencia entre pago y período vigente; no se autoriza alterar fechas históricas, reasignar pagos ni crear comprobantes de prueba para sortearla.

## 20 de diciembre de 2026 — inicio del Campus Estudiante y escenario P04

- El Inicio del Estudiante muestra únicamente aulas derivadas de matrículas activas o finalizadas del estudiante autenticado. Prioriza aulas activas y admite aulas cerradas solo durante `acceso_estudiantes_hasta`; preparación, archivo, retiros y aulas ajenas permanecen excluidos.
- La tarjeta común de aula incorpora el docente principal activo, precargado junto con programa, nivel y período. La política del aula conserva la decisión final sobre cada acceso directo.
- El dashboard estudiantil prioriza aulas y no presenta estadísticas administrativas ni controles de asignaciones o calendario aún no funcionales.
- La autorización posterior permitió crear un escenario completamente nuevo identificado como `PRUEBA CAMPUS P04 2026-12-20`. Los pagos y comprobantes son ficticios, explícitamente no bancarios, y se procesaron mediante los servicios existentes; no se alteraron los pagos históricos ni la contraseña de Shelsy.

## 20 de diciembre de 2026 — organización funcional de secciones

- La navegación interior habilita únicamente Inicio y Contenidos. Asignaciones, Calificaciones, Asistencia y Foros permanecen identificados como próximos destinos no interactivos.
- Secciones utilizan exclusivamente los estados estructurales `borrador` y `publicada`. Toda creación inicia como borrador; el estudiante solo consulta publicadas y conserva el orden docente.
- Información general es la sección institucional inicial: permanece publicada, en orden 1 y no puede eliminarse ni cambiar de título; su descripción sí puede actualizarse.
- El reordenamiento y las mutaciones se ejecutan transaccionalmente con bloqueo del aula. Una sección solo se elimina físicamente si no tiene ningún contenido actual o histórico.
- La administración de secciones se limita al docente vigente de aulas en preparación o activas. Aulas cerradas y archivadas son de consulta según `AulaVirtualPolicy`, sin edición; H04 se conserva para consulta docente histórica.
- H05 continúa pendiente. Esta etapa no consulta ni expone recursos, archivos o metadatos privados.

## 20 de diciembre de 2026 — recursos, calificaciones internas y tareas

- H05 queda resuelto para los contextos habilitados: materiales y evidencias de tareas usan almacenamiento privado, rutas aleatorias, validación de MIME/tamaño y descargas controladas por el vínculo exacto y `AulaVirtualPolicy`; no se exponen rutas ni metadatos privados mediante URLs públicas o consultas por archivo aislado.
- Materiales y anuncios se publican u ocultan dentro del aula. Estudiantes consultan únicamente sección y contenido publicados; aulas cerradas o archivadas no aceptan nuevas mutaciones de contenido.
- El libro del Campus continúa completamente separado de `calificaciones_finales`. Bloques son opcionales, no existe distribución impuesta de 100 puntos ni resultado porcentual global; exoneradas se excluyen del máximo aplicable y pendientes producen resultados provisionales.
- Correcciones, publicaciones y consolidaciones registran historial. Ajustes manuales sobre notas derivadas requieren motivo, usan `ajuste_manual` y no son reemplazados automáticamente.
- Las tareas validan servidor, matrícula, disponibilidad, límite, cierre, tardía, reenvío, intentos y excepciones vigentes. Las evidencias enviadas permanecen inmutables; la calificación por intento consolida según mejor/primero/último/promedio sin publicación automática.

## 21 de diciembre de 2026 — evaluaciones, asistencia y foros funcionales

- Las evaluaciones publicadas congelan sus versiones de pregunta. Cada intento conserva orden de preguntas y opciones, un único vencimiento efectivo calculado por el servidor y revisión optimista por respuesta; recargar no reinicia el tiempo y un vencimiento detectado durante el guardado se confirma antes de responder al estudiante.
- Las claves objetivas y respuestas cortas aceptadas permanecen exclusivamente en servidor. La calificación automática o manual consolida solo el libro interno del Campus, respeta el método entre intentos y nunca actualiza `calificaciones_finales`.
- Los resultados se muestran según el modo inmediato, después del cierre o liberación manual. Esta entrega no revela respuestas correctas, incluso si la estructura permite configurarlas, para preservar futuros intentos.
- La asistencia genera un listado inmutable por sesión reconstruyendo grupo y estado de matrícula en la fecha mediante los historiales existentes. Pendiente no equivale a ausencia; tardanza cuenta como presencia y ausencia justificada permanece como ausencia. Todo cambio registra motivo e historial.
- **Ampliación autorizada del alcance anterior:** el estudiante puede consultar exclusivamente su propia asistencia y resumen. No se generan puntos, sanciones ni calificaciones a partir de asistencia.
- Los foros son textuales, admiten un nivel de respuestas y conservan historial de edición, retiro y moderación. El servidor elimina etiquetas HTML y Blade escapa la salida; aulas no activas o foros cerrados no admiten participación.
- H04 se aplica al listado histórico de asistencia y a las relaciones históricas ya autorizadas. H05 no se amplía: la modalidad `entrega_archivo` de evaluaciones permanece sin interfaz hasta integrarla al almacenamiento privado con vínculos y descargas contextuales.

## 21 de diciembre de 2026 — calendario y reportes funcionales

- El calendario del Campus se deriva en tiempo real de tareas, evaluaciones y sesiones de asistencia; no crea ni sincroniza una tabla de eventos. Cada actividad aporta una fecha principal: límite de tarea, cierre de evaluación o inicio de sesión, utilizando disponibilidad como alternativa cuando no existe cierre o límite.
- Docentes consultan eventos de sus aulas autorizadas, incluidos borradores propios; estudiantes solo reciben contenidos y secciones publicados y sesiones cuyo listado contiene su matrícula. Los filtros de aula se validan contra la colección autorizada y todas las fechas usan `America/Tegucigalpa`.
- Los reportes se limitan a calificaciones internas, asistencia, tareas/entregas e intentos de evaluación. El docente puede filtrar por matrícula contextual; el estudiante queda restringido a su matrícula y solo ve calificaciones publicadas y resultados liberados y completamente revisados.
- La exportación inicial es CSV UTF-8 con BOM y separador punto y coma. Todo valor que pueda iniciar una fórmula de hoja de cálculo se neutraliza antes de escribirlo. Las respuestas usan `no-store` y no incluyen rutas, metadatos privados ni archivos H05.
- Ningún reporte calcula un porcentaje global, modifica `calificaciones_finales` ni traslada notas del Campus al registro oficial.

## 21 de diciembre de 2026 — integración y cierre funcional

- Los botones institucionales conservan `/campus` como página informativa pública y utilizan `login` y `campus.login` como accesos reales. Los enlaces Portal–Campus son explícitos: no autentican ni transfieren la sesión al otro guard.
- La navegación general Asignaciones reúne tareas y evaluaciones de las aulas autorizadas. El estudiante solo consulta contenidos publicados; el docente conserva visibilidad de sus borradores y ningún filtro permite seleccionar un aula ajena.
- El dashboard docente muestra entregas enviadas, no calificadas ni devueltas que requieren revisión. El dashboard estudiante muestra próximas tareas/evaluaciones publicadas. Ambos pueden mostrar anuncios publicados recientes dentro de su contexto autorizado.
- El scheduler operativo mantiene `edma:bloquear-calificaciones` cada hora y `campus:sincronizar-aulas` diariamente a las 00:15, con prevención de solapamiento para la sincronización.

## 21 de diciembre de 2026 — experiencia de evaluaciones

- Consultar instrucciones no inicia ni consume un intento. La interfaz informa duración, disponibilidad e intentos antes de la acción explícita de inicio.
- El intento muestra una pregunta a la vez, progreso y estado de guardado obtenido del servidor. La navegación visual respeta `libre` o `secuencial`; no sustituye `orden_actual`, `revision_respuesta`, los bloqueos ni el vencimiento servidor.
- Los avisos del cliente a cinco y un minuto son informativos. `vence_at` continúa siendo la autoridad y la finalización automática utiliza el endpoint transaccional existente.
- La pantalla final diferencia revisión pendiente y publicación pendiente. Nunca expone claves de respuesta ni una puntuación sin revisión y autorización de resultados.

## 21 de diciembre de 2026 — optimización visual y demostración 16.2–16.5

- Las etiquetas de asignaciones son estados visuales derivados en consulta; no agregan estados persistentes. Consideran publicación y fechas y, para estudiantes, el intento o la entrega de su matrícula: Pendiente, En curso, Entregada, En revisión, Calificada o Vencida.
- Las portadas de aula se resuelven por segmento con recursos institucionales locales. Los segmentos sin imagen usan una alternativa gráfica institucional; no se almacenan rutas nuevas ni se depende de servicios externos.
- El escenario P04 incorpora contenido de inglés identificado con `[PRUEBA 16]`, creado mediante los servicios ordinarios. Conserva sin consumir los intentos de las evaluaciones publicadas y no altera pagos, expedientes ni evaluaciones congeladas.

## 21 de diciembre de 2026 — constructor visual 16.6

- La edición conjunta de configuración y preguntas se limita a borradores sin congelar. La puntuación máxima deriva de la suma de sus preguntas y el orden se guarda en una transacción con revisión del borrador. Las modificaciones de definición crean versiones de banco, las duplicaciones crean preguntas independientes y las eliminaciones desvinculan únicamente preguntas del borrador. Los recursos multimedia quedan pendientes.

## 21 de diciembre de 2026 — multimedia y respuestas por archivo 16.7

- H05 se amplía a evaluaciones mediante los vínculos existentes de versión de pregunta, estímulo e intento. Los recursos de apoyo de preguntas se editan en borradores y se preservan por versión; la reproducción privada valida el contexto y el intento estudiantil vigente, incluida la navegación secuencial.
- Se habilita `entrega_archivo` con revisión manual. La carga se integra en la transacción y revisión de respuesta existentes; los archivos de evidencia permanecen asociados al intento y la consulta docente requiere una entrega finalizada. El esquema y la consolidación de calificaciones permanecen vigentes.

## 21 de diciembre de 2026 — excepciones individuales 16.8

- Los beneficios vigentes de una matrícula se calculan de forma centralizada: intentos y minutos adicionales acumulables, fecha de apertura más temprana y fecha límite/cierre más favorables dentro del aula. Un cierre especial permite una entrega tardía hasta ese límite y la fecha límite aplicada se conserva en cada versión enviada.
- El docente autorizado administra las excepciones desde el detalle de la actividad. La sustitución conserva el registro anterior revocado y una autorización nueva; la retirada registra actor, fecha y motivo. La revocación no cambia intentos iniciados ni envíos históricos. Los estudiantes consultan solo la configuración individual propia.
- La reposición individual mediante un intento adicional utiliza la evaluación existente si las respuestas correctas permanecen protegidas. La publicación de una evaluación diferente con destinatarios individuales queda pendiente de definición estructural.

## 21 de diciembre de 2026 — reutilización de contenidos entre aulas

- El docente vigente puede importar a un aula en preparación o activa desde aulas de origen autorizadas, incluidas las archivadas conforme a H04. Se admiten selección completa, por sección, categoría, contenido y bloque. Las dependencias se copian automáticamente; Información general se reutiliza y los títulos de otras secciones o bloques en conflicto reciben un sufijo.
- Las copias tienen identidad propia y el contenido queda en borrador. Las fechas se desplazan según la diferencia entre fechas de inicio de los grupos y quedan disponibles para revisión. Las evaluaciones nacen sin congelación, resultados liberados ni intentos. Los archivos docentes se validan y copian al almacenamiento privado del destino con nuevas rutas e identificadores, manteniendo H05.
- La confirmación es de uso único durante su vigencia. La importación transaccional conserva el origen y el contenido existente; ningún historial, matrícula, calificación, entrega, asistencia, conversación ni excepción individual se importa.

## 21 de diciembre de 2026 — propuesta 16.11 pendiente de aprobación estructural

- Se solicita personalización de la apariencia del aula mediante portada institucional, color o imagen privada. La revisión de la estructura confirma que requiere campos específicos en `aulas_virtuales` y un vínculo con `aula_archivos`. La propuesta [Personalización visual de aulas](campus/PROPUESTA-16.11-PERSONALIZACION-AULAS.md) queda pendiente de aprobación en Diseño de Base de Datos. Se mantiene vigente el esquema y la apariencia aprobados.

## 22 de diciembre de 2026 — aprobación estructural 16.11 y validación en pruebas

- Se aprueban las tres columnas opcionales `portada_clave`, `portada_color` y `portada_archivo_id`, el índice no único `ix_fk_c01_02`, la FK `fk_c01_02` con acciones NO ACTION predeterminadas y el CHECK `ck_c01_01` de exclusividad. La migración incremental se aplicó únicamente en `system_edma_testing` y superó las pruebas focalizadas. Queda pendiente su aplicación en `system_edma` y la actualización del inventario definitivo. No se ha iniciado la implementación visual.

## 22 de diciembre de 2026 — aplicación definitiva de la ampliación estructural 16.11

- Con autorización expresa y respaldo previo, se aplicó exclusivamente `2026_12_22_000044_add_portadas_to_aulas_virtuales_table.php` en `system_edma`. El CHECK y la FK con NO ACTION predeterminadas son compatibles en MySQL 8.0.30; se confirma la excepción de acciones referenciales de esta FK. Recuentos finales: 82 tablas, 87 migraciones registradas, 13 columnas de aula, 420 columnas en 42 tablas Campus, 91 FK, 89 índices secundarios no únicos, 29 únicos adicionales a las PK y 67 CHECK activos.
- Se conservaron los recuentos de datos (excepto el nuevo registro de migración), los atributos originales de las dos aulas y los tres campos de portada NULL en ambas. Los archivos de entorno permanecen intactos y no hay migraciones pendientes. Se actualiza el inventario estructural definitivo.
- La futura personalización reutilizará archivos privados del contexto académico, con validación de formato, MIME, dimensiones y tamaño, catálogo y paleta autorizados, acceso H05, reemplazo transaccional sin sobrescribir archivos y comprobación de portadas en la limpieza de referencias. Se mantiene la restricción de gestión según rol y estado. Los servicios y la interfaz quedan pendientes.

## 22 de diciembre de 2026 — personalización funcional de aulas 16.11

- Se habilitan cuatro portadas institucionales locales, ocho colores de paleta, imagen privada y restauración automática mediante modal docente. Los tres campos NULL conservan la apariencia vigente. La presentación compartida aplica la configuración a las tarjetas y al encabezado, con retorno seguro a la automática si falta una imagen.
- La carga JPEG, PNG y WebP se limita a 3 MiB y dimensiones validadas, con rutas privadas nuevas por aula. La autorización de gestión se limita al docente vigente en preparación o activa y la lectura usa la política contextual; se mantiene H05. La sustitución transaccional conserva archivos referenciados y la importación preserva la portada del aula de destino. El esquema permanece sin cambios.
- Validación funcional: 6 pruebas focalizadas, 486 aserciones satisfactorias, compilación Vite y revisión visual en Chrome en escritorio y móvil.

## 22 de diciembre de 2026 — supervisión administrativa y terminología 16.12

- Administración supervisa las aulas desde Gestión académica del Portal, mediante la sesión `web` y el rol Administrador activo. La consulta institucional incluye indicadores, filtros, datos académicos, cantidades de contenidos y apariencia seleccionada. Las imágenes personalizadas se identifican por su modalidad privada; los archivos, respuestas, entregas y calificaciones individuales quedan protegidos por H04/H05 y las políticas contextuales de Campus.
- Se identifican grupos con asignación docente activa sin aula y su elegibilidad. La sincronización explícita reutiliza los servicios del ciclo de vida y preserva su idempotencia; la consulta no altera los estados. Administración mantiene el acceso a la gestión académica del grupo existente, cuya operación es independiente de la gestión pedagógica docente.
- Se adopta «Evaluaciones» como denominación general visible, «Crear evaluación» como acción de creación y Examen/Quiz para los tipos correspondientes. Se conservan rutas, tipos internos y el constructor. Validación focalizada: 9 pruebas y 541 aserciones satisfactorias.

## 29 de diciembre de 2026 · 16.13.A

Las asignaciones del aula reúnen tareas y evaluaciones con las mismas condiciones individuales que el listado general. El estudiante edita exclusivamente su borrador. Guardarlo conserva los adjuntos salvo reemplazo explícito y el envío consume un intento. La revisión docente identifica la versión enviada dentro de la tarea y conserva el filtro al regresar.

## 29 de diciembre de 2026 · 16.13.B

El registro masivo de asistencia solo marca estudiantes pendientes antes de confirmar. El docente guarda las filas modificadas por actividad interna en una transacción, con control de edición concurrente y auditoría por estudiante. La publicación conserva su acción independiente. La revisión consecutiva cuenta intentos enviados con respuestas sin puntuar y prioriza completar el intento abierto.

## 29 de diciembre de 2026 · 16.13.C

El resumen de importación y la copia usan el mismo conjunto de contenidos. Las selecciones de sección, tipo y elemento se unen sin duplicados. Las dependencias se indican por separado. Si cambia el conjunto confirmado se requiere otra revisión. Se conservan el acceso histórico autorizado, la protección de archivos y la confirmación de uso único.

Los anuncios recientes apuntan a su tarjeta dentro de Contenidos. Mis aulas valida los estados según el rol. El estudiante puede filtrar activas y cerradas, siempre dentro de la ventana autorizada. La vista previa de imagen móvil es local hasta guardar.

## 16.14 — Indicadores académicos (29 de diciembre de 2026)

Asignaciones cuenta acciones pendientes según el rol. Calendario indica actividad próxima a 60 días y muestra exclusivamente tareas, exámenes y quiz con fechas efectivas por usuario. Se excluyen las sesiones de la agenda de ambos roles. Se conservan horarios, asistencia y permisos. Ver 16-CALENDARIO-REPORTES-FUNCIONAL.md.

## 16.15 y 16.16 · 29 de diciembre de 2026

- 16.15. En Reportes, el docente puede descargar calificaciones internas y asistencia en Excel y PDF. Se conserva el CSV autorizado. La asistencia se filtra por fecha local de inicio, con extremos inclusivos. Los totales por matrícula solo consideran sesiones registradas. Tardanzas y ausencias justificadas están incluidas respectivamente en asistencias y ausencias. Las calificaciones internas no se trasladan al registro oficial.
- 16.16. En Asistencia, el docente de un aula activa puede previsualizar los turnos activos del grupo, excluir fechas no lectivas y confirmar la selección. Se vuelven a consultar permisos, fechas, horarios y conflictos bajo bloqueo transaccional. Se conservan las sesiones previas, la creación manual y la exclusión del calendario. El listado queda pendiente de registro.

## 30 de diciembre de 2026 · P01.3-B · Vigencia compartida

Portal y Campus mantienen cuentas y evidencias por guard dentro de una sesión física común. Las versiones de cuenta y rol y el id de asignación acotan los permisos obtenidos en el ingreso. Cada guard requiere su vínculo HMAC vigente. Al rotar la sesión se coordinan ambos vínculos sin ampliar su vigencia. Los cambios de contraseña invalidan las credenciales previas de la cuenta. Los formularios con CSRF anterior requieren recarga sin reenvío automático. Se mantienen los permisos académicos, la pertenencia y las reglas de negocio. Véanse [implementación y límites](PORTAL-P01.3-B.md) y [validaciones pendientes](PORTAL-EDMA.md).

## 31 de diciembre de 2026 · Duración y cambio de contraseña

Se aprueba el cierre técnico de P01.3-B. Cada ingreso en Campus o Portal admite 120 minutos de inactividad renovable y 720 minutos absolutos sin prórroga. La actividad de un guard deja intacto al otro. Rotar conserva ambos plazos. La navegación interactiva y los guardados de respuestas y notas en lote pueden renovar la inactividad. Los sondeos no la renuevan. El vencimiento exige nuevo ingreso sin reenvíos automáticos. Se conservan tiempos, intentos y respuestas académicas.

P01.3-C exige la contraseña actual en el cambio voluntario. La autenticación temporal vigente basta para el obligatorio. Al cambiar, solo continúa la autenticación autorizada de esa cuenta. Una identidad distinta conserva su acceso. Se mantienen pendientes la validación de infraestructura y la evaluación de avisos y protección de borradores sin prorrogar exámenes. [Política y transición](PORTAL-P01.3-B.md).
