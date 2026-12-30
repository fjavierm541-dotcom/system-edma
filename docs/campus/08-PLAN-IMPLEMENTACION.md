# Plan de implementación incrementada

## Etapa 0 — inspección y protección
- Abrir el repo existente, revisar AGENTS.md, versiones Laravel/PHP/MySQL, modelos, migraciones, permisos y estructura actual. Verificar branch y git status; preservar cambios locales. No tocar .env ni secretos.
- Crear copia de seguridad desde MySQL Workbench antes de aplicar posteriormente; verificar restaurabilidad sobre base aparte. No importar respaldo de estructura en system_edma (contiene DROP TABLE).
- Verificar configuración de testing y base aislada MySQL; no correr pruebas con traits destructivos ni migraciones hasta verificar el destino y autorización. No SQLite como única comprobación de integridad MySQL.
- No migrate:fresh/refresh/reset, db:wipe, rollback, DROP/TRUNCATE ni seeders contra actual. No ejecutar migraciones en primera fase. No publicar ni hacer commit/push sin permiso.

## Etapa 1 — esquema y modelos (por bloque)
Cada tarea implementa únicamente migraciones nuevas y modelos relacionados, incluyendo relaciones/casts/SoftDeletes y ajuste aditivo del modelo PeriodoAcademico en A. Usar nombres de tablas explícitos cuando pluralización no coincida. Verificar FK, índices, tipos, valores por defecto, down inverso. No crear controladores, vistas, servicios de negocio ni scheduler en esta etapa; documentar reglas exigidas y pendientes para siguientes tareas. Las migraciones de creación tendrán fecha posterior a las existentes, orden estricto y nombres únicos.

| Número | Bloque | Migración |
|---:|---|---|
| 1 | A | add_dias_acceso_post_cierre_to_periodos_academicos_table |
| 2 | A | create_aulas_virtuales_table |
| 3 | A | create_aula_secciones_table |
| 4 | A | create_aula_contenidos_table |
| 5 | B | create_aula_archivos_table |
| 6 | B | create_aula_materiales_table |
| 7 | B | create_aula_archivos_vinculos_table |
| 8 | B | create_aula_anuncios_table |
| 9 | B | create_aula_anuncio_archivos_table |
| 10 | C | create_aula_bloques_calificacion_table |
| 11 | C | create_aula_actividades_table |
| 12 | C | create_aula_calificaciones_table |
| 13 | C | create_aula_historial_calificaciones_table |
| 14 | C | create_aula_calificacion_archivos_table |
| 15 | D | create_aula_tareas_table |
| 16 | D | create_aula_tarea_modalidades_table |
| 17 | D | create_aula_tarea_entregas_table |
| 18 | D | create_aula_tarea_entrega_versiones_table |
| 19 | D | create_aula_tarea_entrega_archivos_table |
| 20 | D | create_aula_tarea_entrega_enlaces_table |
| 21 | D | create_aula_tarea_excepciones_table |
| 22 | D | create_aula_tarea_historial_puntuaciones_table |
| 23 | E | create_aula_evaluaciones_table |
| 24 | E | create_aula_preguntas_table |
| 25 | E | create_aula_pregunta_versiones_table |
| 26 | E | create_aula_pregunta_opciones_table |
| 27 | E | create_aula_pregunta_respuestas_aceptadas_table |
| 28 | E | create_aula_pregunta_archivos_table |
| 29 | E | create_aula_evaluacion_estimulos_table |
| 30 | E | create_aula_evaluacion_estimulo_archivos_table |
| 31 | E | create_aula_evaluacion_preguntas_table |
| 32 | E | create_aula_evaluacion_intentos_table |
| 33 | E | create_aula_evaluacion_intento_preguntas_table |
| 34 | E | create_aula_evaluacion_intento_opciones_table |
| 35 | E | create_aula_evaluacion_excepciones_table |
| 36 | E | create_aula_evaluacion_historial_respuestas_table |
| 37 | E | create_aula_evaluacion_intento_archivos_table |
| 38 | F | create_aula_sesiones_clase_table |
| 39 | F | create_aula_asistencias_table |
| 40 | F | create_aula_historial_asistencias_table |
| 41 | G | create_aula_foros_table |
| 42 | G | create_aula_foro_participaciones_table |
| 43 | G | create_aula_foro_historial_participaciones_table |
| 44 | A | add_portadas_to_aulas_virtuales_table (22-12-2026) |

Nota: A contiene 5 migraciones (4 originales y la ampliación #44 del 22-12-2026); B 5; C 5; D 8; E 15; F 3; G 3. Índices de FK con cobertura explícita; no añadir redundantes. Para down, el orden inverso importa; operaciones destructivas solo en base desechable con autorización.

## Puertas de verificación por bloque
- Antes: comparar contrato con migrations y schema local. Reportar discrepancia si una tabla o columna ya existe; no crear duplicados ni envolver errores con hasTable/hasColumn indiscriminadamente.
- Después: revisión de diff, php -l sobre archivos modificados, git status --short, comparar migraciones/columnas/FK/índices con JSON, revisar modelos y nombres. php artisan migrate:status o --pretend únicamente si el usuario autoriza conexión/contexto; simulación no prueba restricciones reales. No llamar migrate sobre actual.
- Cuando ambas partes aprueben, aplicar primero a base MySQL de prueba aislada con esquema anterior reproducible; verificar migra adelante, restricciones, down/reaplicación solo en dicha base. Verificar que datos del esquema anterior permanecen. Solicitar aprobación separada antes de aplicar mediante php artisan migrate a la base de trabajo con respaldo. No migrate:fresh.
- Entregar resumen de archivos, dependencias, resultados reales y pruebas omitidas; conservar evidencias de revisión. No declarar probado lo que no se ejecutó.

## Cierre de las etapas 0 y 1 — 19 de diciembre de 2026

Los siete bloques A–G están implementados y validados estructuralmente en ambas bases MySQL 8.0.30. La auditoría confirmó la coincidencia del esquema con el diccionario aprobado y entre `system_edma` y `system_edma_testing`, sin migraciones pendientes.

| Indicador | Resultado en cada base |
|---|---:|
| Tablas totales (incluida migrations) | 82 |
| Migraciones registradas | 86 |
| Tablas nuevas del Campus | 42 |
| Migraciones nuevas del Campus | 43 |
| Columnas en tablas nuevas | 417 |
| Claves foráneas nuevas | 90 |
| Restricciones únicas adicionales a las PK | 29 |
| Índices secundarios no únicos | 88 |
| Restricciones CHECK activas | 66 |

Se conserva la columna adicional `periodos_academicos.dias_acceso_post_cierre`. H01 (historial de estados de matrícula), H02 (redondeo oficial) y H03 (aislamiento de pruebas) están corregidos y aprobados. Las pruebas funcionales específicas de H01 y H02 finalizaron con 2 pruebas, 526 aserciones y cero errores. El archivo `tests/Feature/CampusCorreccionesH01H02Test.php` es reutilizable; utiliza datos ficticios dentro de transacciones de prueba revertidas y verifica la conservación de los recuentos preexistentes.

La cuenta local exclusiva `edma_testing` dispone de permisos limitados a `system_edma_testing`; su acceso a `system_edma` está denegado. Antes de cada prueba que pueda escribir, verificar el destino con SELECT DATABASE(), la identidad con CURRENT_USER(), el aislamiento y la configuración efectiva; conservar el esquema aplicado y utilizar transacciones de datos reversibles.

**Estado:** implementación estructural completada y aprobada. Las funcionalidades del Campus todavía requieren desarrollo y pruebas; continuar con la etapa 2 únicamente dentro del alcance expresamente autorizado.

## Ampliación estructural 16.11 — 22 de diciembre de 2026

La migración #44 fue validada primero en `system_edma_testing` (2 pruebas, 95 aserciones) y aplicada a `system_edma` con autorización expresa y respaldo previo. Se agregó exclusivamente la configuración de portada a `aulas_virtuales`, con FK `fk_c01_02` NO ACTION predeterminada por compatibilidad con el CHECK `ck_c01_01` de MySQL 8.0.30 e índice no único `ix_fk_c01_02`.

| Indicador | Resultado tras ampliación |
|---|---:|
| Tablas totales | 82 |
| Migraciones registradas | 87 |
| Tablas del Campus | 42 |
| Migraciones incrementales del Campus | 44 |
| Columnas en `aulas_virtuales` | 13 |
| Columnas en tablas del Campus | 420 |
| Claves foráneas del Campus | 91 |
| Restricciones únicas adicionales a PK | 29 |
| Índices secundarios no únicos | 89 |
| CHECK activos | 67 |

En `system_edma` se conservaron los recuentos de las tablas existentes (solo aumentó el registro de migraciones), los atributos previos de las dos aulas y sus portadas automáticas con los tres campos NULL. Se verificó que los archivos de entorno permanecen intactos y que no hay migraciones pendientes. El nuevo inventario sustituye los recuentos del cierre del día 19 sin alterar ese registro histórico. La personalización funcional y los controles de archivos específicos de portada siguen pendientes.

## Personalización visual funcional 16.11 — 22 de diciembre de 2026

Implementados el catálogo institucional local, paleta de colores, carga y restauración de imagen personalizada, modal con previsualización, resolución compartida en tarjetas y encabezado, autorización y almacenamiento privado H05. Se validaron las operaciones y regresiones con 6 pruebas y 486 aserciones, compilación Vite y revisión visual de escritorio y celular. La configuración de apariencia y los datos académicos permanecen independientes. No se agregó ninguna migración.

## Supervisión administrativa y terminología 16.12 — 22 de diciembre de 2026

Implementado el acceso de Administración a Aulas virtuales en Gestión académica del Portal, con listado, filtros, indicadores, detalle operativo y detección de grupos con asignación activa sin aula. La sincronización explícita emplea el ciclo de vida aprobado; las consultas administrativas se limitan a información académica y agregados, respetando H04/H05. Se unificó la terminología visible de Evaluaciones y Crear evaluación. Validación focalizada de 9 pruebas y 541 aserciones en `system_edma_testing`. El esquema permanece vigente.

## Punto 02 funcional — infraestructura y acceso a aulas (20-12-2026)

Implementados el servicio idempotente de creación automática, sincronización de grupos preexistentes, ciclo de vida, política contextual, consulta histórica H04 limitada, listado Mis aulas y vista interior inicial. No incluye contenidos ni módulos B–G funcionales. H05 continúa pendiente antes de cualquier exposición de archivos.

Ajuste del 21-12-2026: creación en preparación al asignar un docente autorizado, aun sin matrícula, con sincronización de grupos existentes y activación estudiantil condicionada al inicio, cierre de matrícula y matrícula activa. Se conserva la creación administrativa excepcional y el ciclo histórico.

## Etapa 2 — servicios, políticas y pruebas de negocio (posterior, por bloque)

Pendientes técnicos obligatorios de la auditoría:

- **H04:** implementar y probar consultas históricas autorizadas que requieran `withTrashed()`, comprobando la pertenencia y los permisos de acceso por contexto.
- **H05 (resuelto para puntos 06–08):** materiales y evidencias de tareas utilizan almacenamiento privado, validación real y respuestas de descarga vinculadas al contexto autorizado. Los módulos futuros deberán aplicar el mismo mecanismo antes de exponer archivos.

1. Infraestructura: creación idempotente, preparación, inicio y cierre/archivo por fechas, pertenencia y copia.
2. Recursos: upload/descarga privada, tipos, límites configurables, archivos inmutables y anuncio programado.
3. Calificaciones: consolidar/publish/unpublish, manual override, notas pendientes/exoneradas, reporte parcial/final, independencia oficial.
4. Tareas: modalidades, fechas, reenvío, borradores/versiones, excepciones/revocación, archivos y audit.
5. Evaluaciones: banco, versión congelada, preguntas/estímulos, temporizador general, autosave con revisión, orden estable, recuperación, submit idempotente, auto/manual, entrega_archivo, auditorías, políticas de liberación.
6. Asistencia: generación de sesiones, listado histórico, asistencia y reporte sin nota.
7. Foros: publicación, una respuesta de profundidad, moderación, cierre/copia.

### Avance funcional P09–P11 (21-12-2026)

- P09 operativo en alcance esencial: configuración/publicación, preguntas objetivas y textuales, orden persistente, intentos, temporizador general con autoridad de servidor, guardado con revisión, cierre manual/por tiempo, calificación automática/manual, liberación de resultados y consolidación interna.
- P10 operativo: sesiones, listado histórico, registro individual/grupal, estados aprobados, justificación, auditoría, resumen docente y consulta individual del estudiante.
- P11 operativo: creación/publicación, temas, un nivel de respuestas, edición/retiro por autor, moderación, cierre y saneamiento de contenido.
- Pendientes delimitados: archivos/estímulos de evaluación, excepciones administrables desde interfaz, edición versionada de preguntas ya publicadas y generación automática de sesiones desde horarios. No bloquean los flujos esenciales entregados.

### Avance funcional P12–P13 (21-12-2026)

- P12 operativo: vista mensual, próximos eventos, filtros por aula/tipo, enlaces contextuales y proyección autorizada de tareas, evaluaciones y sesiones sin persistencia duplicada.
- P13 operativo: consulta y CSV seguro de calificaciones internas, asistencia, seguimiento de tareas y resultados autorizados de evaluaciones. Docentes filtran por estudiante; estudiantes reciben únicamente su información publicada.
- No se incorporaron calendario manual, formatos PDF/XLSX, reportes oficiales ni agregaciones porcentuales globales.

### Integración y cierre P14–P15 (21-12-2026)

- Los accesos públicos y los portales enlazan explícitamente los login reales de Portal y Campus mediante rutas nombradas, sin transferir autenticación entre guards.
- La opción general Asignaciones consolida tareas y evaluaciones autorizadas. Los paneles incorporan entregas pendientes para docentes, próximas asignaciones para estudiantes y anuncios publicados recientes.
- El cierre exige una sola suite general sobre `system_edma_testing`, compilación Vite, caché de vistas, revisión de rutas, scheduler y `git diff --check`. No amplía los pendientes avanzados ya delimitados.

Casos mínimos: permisos de estudiantes distintos y docentes no asignados; cambio/retorno grupo; acceso antes de inicio, cerrado, archivado; archivos copiados y reemplazados sin perder original; no exponer claves; intentos concurrentes (uno activo), expiry con conexión caída, actualización obsoleta, reenvío y prórroga; tareas puntuales/tardías, cero frente a NULL; revisión y publicación no alteran oficial; asistencia cancelada/pendiente y cambio de grupo; respuesta a padre de otro foro/anidada; copy sin registros personales.

## Etapa 3 — interfaz
Desarrollar portales por funcionalidades solo después de validar esquema y reglas. No es parte del primer encargo a Codex.

## 16.13.A · 29 de diciembre de 2026

Implementación de fechas efectivas, acceso a pendientes, continuación de borradores y listado conjunto por aula. Pendientes de validación HTTP en system_edma_testing y comprobación visual móvil. Los bloques B y C quedan fuera de esta entrega.

## 16.13.B · 29 de diciembre de 2026

Registro rápido de asistencia, guardado conjunto de calificaciones internas y revisión consecutiva de intentos. La ruta campus.aulas.calificaciones.lote exige la versión de cada fila modificada. Ante un conflicto se revierte el lote y se identifica la fila. La vista de evaluación admite revision=pendientes y conserva el filtro al guardar. Validación focalizada con transacciones en system_edma_testing.

## 16.13.C · 29 de diciembre de 2026

Resumen efectivo antes de importar, acceso directo a anuncios, filtro por rol y previsualización móvil de portadas. Pruebas HTTP focalizadas en system_edma_testing y revisión en Edge a 360 y 390 px.

**Cierre técnico del punto 16.13.** Se validaron A (asignaciones y entregas), B (asistencia, calificaciones y revisión) y C (importación, anuncios, filtros y portadas). El cierre se limita a las once recomendaciones aprobadas.

## 16.14 — Indicadores académicos (29 de diciembre de 2026)

Asignaciones cuenta acciones pendientes según el rol. Calendario indica actividad próxima a 60 días y muestra exclusivamente tareas, exámenes y quiz con fechas efectivas por usuario. Se excluyen las sesiones de la agenda de ambos roles. Se conservan horarios, asistencia y permisos. Ver 16-CALENDARIO-REPORTES-FUNCIONAL.md.

## 16.15 y 16.16 · 29 de diciembre de 2026

- 16.15. En Reportes, el docente puede descargar calificaciones internas y asistencia en Excel y PDF. Se conserva el CSV autorizado. La asistencia se filtra por fecha local de inicio, con extremos inclusivos. Los totales por matrícula solo consideran sesiones registradas. Tardanzas y ausencias justificadas están incluidas respectivamente en asistencias y ausencias. Las calificaciones internas no se trasladan al registro oficial.
- 16.16. En Asistencia, el docente de un aula activa puede previsualizar los turnos activos del grupo, excluir fechas no lectivas y confirmar la selección. Se vuelven a consultar permisos, fechas, horarios y conflictos bajo bloqueo transaccional. Se conservan las sesiones previas, la creación manual y la exclusión del calendario. El listado queda pendiente de registro.

Cierre técnico del plan complementario. Validación focalizada en system_edma_testing y revisión móvil a 360 y 390 px. Pendiente la aceptación funcional definitiva del cliente.
