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

Nota: A contiene 4 migraciones; B 5; C 5; D 8; E 15; F 3; G 3. Índices de FK con cobertura explícita; no añadir redundantes. Para down, el orden inverso importa; operaciones destructivas solo en base desechable con autorización.

## Puertas de verificación por bloque
- Antes: comparar contrato con migrations y schema local. Reportar discrepancia si una tabla o columna ya existe; no crear duplicados ni envolver errores con hasTable/hasColumn indiscriminadamente.
- Después: revisión de diff, php -l sobre archivos modificados, git status --short, comparar migraciones/columnas/FK/índices con JSON, revisar modelos y nombres. php artisan migrate:status o --pretend únicamente si el usuario autoriza conexión/contexto; simulación no prueba restricciones reales. No llamar migrate sobre actual.
- Cuando ambas partes aprueben, aplicar primero a base MySQL de prueba aislada con esquema anterior reproducible; verificar migra adelante, restricciones, down/reaplicación solo en dicha base. Verificar que datos del esquema anterior permanecen. Solicitar aprobación separada antes de aplicar mediante php artisan migrate a la base de trabajo con respaldo. No migrate:fresh.
- Entregar resumen de archivos, dependencias, resultados reales y pruebas omitidas; conservar evidencias de revisión. No declarar probado lo que no se ejecutó.

## Etapa 2 — servicios, políticas y pruebas de negocio (posterior, por bloque)
1. Infraestructura: creación idempotente, preparación, inicio y cierre/archivo por fechas, pertenencia y copia.
2. Recursos: upload/descarga privada, tipos, límites configurables, archivos inmutables y anuncio programado.
3. Calificaciones: consolidar/publish/unpublish, manual override, notas pendientes/exoneradas, reporte parcial/final, independencia oficial.
4. Tareas: modalidades, fechas, reenvío, borradores/versiones, excepciones/revocación, archivos y audit.
5. Evaluaciones: banco, versión congelada, preguntas/estímulos, temporizador general, autosave con revisión, orden estable, recuperación, submit idempotente, auto/manual, entrega_archivo, auditorías, políticas de liberación.
6. Asistencia: generación de sesiones, listado histórico, asistencia y reporte sin nota.
7. Foros: publicación, una respuesta de profundidad, moderación, cierre/copia.

Casos mínimos: permisos de estudiantes distintos y docentes no asignados; cambio/retorno grupo; acceso antes de inicio, cerrado, archivado; archivos copiados y reemplazados sin perder original; no exponer claves; intentos concurrentes (uno activo), expiry con conexión caída, actualización obsoleta, reenvío y prórroga; tareas puntuales/tardías, cero frente a NULL; revisión y publicación no alteran oficial; asistencia cancelada/pendiente y cambio de grupo; respuesta a padre de otro foro/anidada; copy sin registros personales.

## Etapa 3 — interfaz
Desarrollar portales por funcionalidades solo después de validar esquema y reglas. No es parte del primer encargo a Codex.
