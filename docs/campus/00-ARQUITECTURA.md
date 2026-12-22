# Arquitectura y contrato de integración Campus EDMA
Versión 2026-12-17-r1. Diseño aprobado; no aplicado. Fuente: documento funcional (4.7, 4.8 y 4.10), decisiones de 16–17/12/2026 y revisión del respaldo Edma_actual_estructura.sql (40 CREATE TABLE, 64 FK, MySQL 8.0.30, no Campus). No se inspeccionó el repositorio local ni base en vivo. No ejecutar el respaldo SQL como migración.

## Inventario
| Bloque | Tablas | Columnas | FK |
|---|---:|---:|---:|
| A Infraestructura del aula virtual | 3 | 30 | 4 |
| B Recursos y almacenamiento | 5 | 47 | 10 |
| C Actividades y calificaciones | 5 | 59 | 13 |
| D Tareas y entregas | 8 | 74 | 15 |
| E Exámenes y quices | 15 | 144 | 32 |
| F Asistencia | 3 | 35 | 9 |
| G Foros | 3 | 28 | 7 |
| Total | 42 | 417 | 90 |

Además una columna en periodos_academicos; 43 migraciones previstas. Base proyectada: 82 tablas si la base real sigue en 40. El JSON 09-ESQUEMA.json contiene el inventario machine-readable, no SQL ejecutable. Docs por bloque contienen diccionario, claves, índices y reglas. El conteo anterior del E era erróneo: 144 tras revisión_respuesta, no 142; mismas columnas ya listadas.

## Diagrama de integración (conceptual)
```mermaid
flowchart LR
  P[periodos_academicos] --> G[grupos]
  G --> A[aulas_virtuales]
  G --> GD[grupo_docentes]
  G --> M[matriculas]
  A --> S[aula_secciones]
  S --> C[aula_contenidos]
  C --> R[aula_materiales]
  C --> F[aula_foros]
  C --> AC[aula_actividades]
  A --> AN[aula_anuncios]
  A --> B[aula_bloques_calificacion]
  B --> AC
  AC --> T[aula_tareas]
  AC --> E[aula_evaluaciones]
  AC --> N[aula_calificaciones]
  M --> N
  M --> D[aula_tarea_entregas]
  T --> D
  M --> I[aula_evaluacion_intentos]
  E --> I
  A --> SC[aula_sesiones_clase]
  SC --> AS[aula_asistencias]
  M --> AS
  M --> O[calificaciones_finales]
```

El diagrama conceptual no representa todas las FK; el JSON y tablas de cada bloque sí listan todas. Matrícula identifica contexto académico; los actores referencian users.id. Relación docente: users.persona_id → personas.id → empleados.persona_id → docentes.empleado_id → grupo_docentes.docente_id (verificar relación real en modelo). Estudiante: users.persona_id → estudiantes.persona_id → matriculas.estudiante_id. Autorización docente requiere asignación al grupo y vigencia; admin según permisos existentes. Un rol por sí solo no autoriza cualquier recurso.

## Convenciones y límites
- PK BIGINT UNSIGNED; timestamps Laravel nullable, soft deletes donde se indica. NOT NULL si columna marcada no nula, sin default cuando no se especifica. Tipos DATETIME/TIMESTAMP según diccionario, garantizar coherencia de zona horaria de app y conexión; convertir horarios de origen usando horarios.zona_horaria y no reinterpretar datos previos. fecha_fin DATE inclusiva; cierre del aula posterior al último día. Disponibilidad con apertura inclusiva, límite de entregas puntual inclusivo, rechazo de intento a partir de vence_at. No reloj del cliente como autoridad.
- Todas las FK nuevas ON DELETE RESTRICT / ON UPDATE CASCADE. Nombres cortos únicos en esquema; índices compuestos y únicos según diccionario, claves FK sin prefijo cubierto reciben índice simple explícito. No duplicar índices. Si hay nombre duplicado con base real o convención incompatible, comunicar y usar alias corto equivalente.
- Checks sugeridos para dominios locales (estado/tipo/método, boolean, orden positivo, puntos no negativos, rangos locales de fechas) cuando compatibles con versión real; reglas con columnas FK/relaciones y estados históricos en servicio, no recrear error 3823. No cambiar acción FK para forzar CHECK. El esquema no fuerza por sí solo todas las reglas de negocio.
- No duplicar información de padres derivable (grupo/aula/periodo). Actividad exactamente un subtipo adecuado: material/foro no generan actividad; tarea/evaluacion generan actividad + subtipo; actividad_manual solo actividad. Publicación y cambio de tipo protegidos por servicio. No eliminar contenido histórico mediante cascade ni carga de fixtures destructivos.
- Reglas de concurrencia: transacción + filas padre bloqueadas, orden de locks documentado y consistente entre todos los servicios; para máximo de intentos sincronizar sobre evaluación/tarea y matrícula o entrega; no mantener lock durante carga de archivos. Verificar permisos y límite exacto al confirmar. Autosave usa revisión esperada compare-and-update, también para opciones y vínculos de archivo. Finalización una sola vez e idempotente tanto scheduler como manual. Mantener intento/orden congelado; reanudar sin crear nuevo. Si se desconecta, solo respuestas efectivamente guardadas.
- Archivos privados: relacionar descarga con contenido/entrega/nota/foro/in intento autorizado, no ID directo; nombre/ruta generados, validar MIME real/tamaño, no servir activo como HTML ejecutable; sin almacenar texto plano de credenciales. Inmutabilidad archivo ya disponible/vinculado; auditoría y limpieza de huérfanos sin eliminar evidencia. Sin acceso a claves correctas de preguntas durante intento.
- Historial de grupo: reconstruir al momento de la sesión/entrega, usando grupo actual e historial ordenado por cambiado_at y id, estado histórico (aprobación/retirada); no usar grupo actual para filtrar históricos del aula de origen. Acceso ordinario estudiante solo matrícula válida de grupo actual; historial visible a responsables autorizados, no al antiguo estudiante en aula antigua. Si falta historial fiable, no adivinar ni asignar ausencias retroactivamente; consultar Administración.
- No alterar calificaciones_finales ni notas oficiales automáticamente. Se conservan estados/publicaciones/rectificaciones y el resumen del Campus separadamente. Al registrar la nota oficial, Laravel debe redondearla al entero más próximo con `round($nota, 0, PHP_ROUND_HALF_UP)`, conservando `nota_final` como `DECIMAL(5,2)` y la precisión de cada actividad del Campus.
- Estado aula: preparacion, activa, cerrada (solo lectura estudiante hasta acceso_estudiantes_hasta; revisión de actividades ya enviadas por docente), archivada (consulta/reutilización docente autorizada, sin acceso estudiante). Crear desde la asignación docente autorizada a un grupo válido, incluso sin matrícula, o al cierre de matrícula si existe matrícula activa; alta administrativa excepcional. Activar al inicio del grupo con cierre de matrícula transcurrido y matrícula activa. Validar fechas en el servidor incluso si el scheduler no corrió; conservar estados históricos sin retrocesos.
- Calendario derivado de sesiones y fechas publicadas de tareas, evaluaciones y manuales; no eventos externos, feriados, reuniones ni tabla extra.
- Los detalles operativos no acordados expresamente (longitudes de texto menores de bloques iniciales, nombres de índices, forma técnica del compare-and-update y formato de exportación) se concretan como propuesta de implementación sin cambiar funcionalidad, a verificar con repositorio antes de migraciones.
