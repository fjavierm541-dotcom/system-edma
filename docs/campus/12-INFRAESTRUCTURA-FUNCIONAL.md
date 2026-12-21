# Infraestructura, acceso y administración de aulas virtuales

**Estado:** implementado para revisión el 20-12-2026. Alcance limitado a creación, ciclo de vida, autorización, listado y vista interior inicial.

## Creación automática

`CrearAulaVirtualService` crea una única aula por grupo dentro de una transacción. Bloquea primero el grupo, comprueba la restricción `uq_c01_01`, exige cierre de matrícula configurado y ya transcurrido, al menos una matrícula activa y grupo no cancelado. La creación incluye la sección publicada **Información general**. Las llamadas repetidas devuelven la misma aula y completan la sección inicial si falta.

`SincronizarAulasVirtualesService` descubre grupos elegibles anteriores y nuevos. Se ejecuta:

- diariamente a las 00:15 mediante `campus:sincronizar-aulas`;
- al consultar Mis aulas, limitado a los grupos vigentes del usuario autenticado.

No se crean aulas cuando `fecha_fin_matricula` es `NULL`, mientras la matrícula continúa abierta, para grupos cancelados o sin matrícula activa. La creación anticipada queda disponible únicamente como parámetro explícito del servicio para una futura operación administrativa autorizada; no existe un control de interfaz para ella en esta etapa.

## Ciclo de vida

`GestionarCicloVidaAulaService` aplica transiciones monotónicas:

1. `preparacion`: antes de `grupos.fecha_inicio`.
2. `activa`: desde el inicio hasta el último día de clases, ambos inclusivos.
3. `cerrada`: después del último día, durante `periodos_academicos.dias_acceso_post_cierre`.
4. `archivada`: después de terminar la ventana de consulta estudiantil.

El servidor usa `America/Tegucigalpa`, configurado por el proyecto. `acceso_estudiantes_hasta` se calcula desde el final inclusivo de `grupos.fecha_fin`. Las transiciones no retroceden de forma ordinaria.

## Autorización

`AulaVirtualPolicy` recibe siempre el usuario del guard `campus`.

- Docente vigente: puede ver su aula cuando existe una asignación `grupo_docentes.activo = true`. Puede gestionar únicamente estados preparación, activa y cerrada.
- Reasignación: al desactivar la asignación anterior se pierde inmediatamente acceso al aula vigente; la nueva asignación lo obtiene.
- Estudiante: puede ver únicamente el aula del `grupo_id` actual de una matrícula activa o finalizada. No accede durante preparación ni después del archivo. En estado cerrada solo accede hasta `acceso_estudiantes_hasta`.
- Retiro/cancelación/rechazo: no autorizan acceso ordinario.
- Cambio de grupo: el aula anterior deja de ser accesible y el aula del grupo actual pasa a ser la única elegible.
- La modificación directa de URL devuelve 403 sin actualizar el recurso solicitado.

### H04 — consulta histórica autorizada

Se añadieron relaciones históricas explícitas con `withTrashed()` para grupo, nivel, programa y período. Solo se usan después de construir el conjunto autorizado:

- un docente con asignación histórica inactiva puede consultar un aula **archivada** de ese grupo;
- no puede gestionar el aula;
- docentes ajenos no obtienen acceso;
- un estudiante no recupera el aula de un grupo anterior ni un aula archivada;
- las consultas ordinarias continúan excluyendo registros eliminados lógicamente.

H04 queda atendido para el alcance de infraestructura. Cada módulo posterior deberá aplicar la misma pertenencia histórica a sus propios recursos. H05 continúa pendiente; esta etapa no consulta ni expone archivos o metadatos privados.

## Interfaz y rutas

| Método | Ruta | Nombre | Uso |
|---|---|---|---|
| GET | `/campus-edma/mis-aulas` | `campus.aulas` | Listado, búsqueda y filtro por estado |
| GET | `/campus-edma/aulas/{aulaVirtual}` | `campus.aulas.show` | Vista interior autorizada |

Las tarjetas muestran programa, nivel, grupo, segmento, período y estado real. La vista interior muestra únicamente información académica general; recursos, tareas, evaluaciones, asistencia, calificaciones y foros permanecen fuera de alcance.

## Revisión visual de Shelsy

Consulta read-only en `system_edma` para `EDMA-2026-0001`, Shelsy Leonela Lovo Estrada:

- estudiante activo;
- usuario activo;
- ninguna matrícula registrada, incluida consulta de matrículas eliminadas lógicamente;
- sin grupo asociado y, por tanto, sin aula autorizable.

No se creó grupo, matrícula ni aula, porque hacerlo alteraría su expediente sin fundamento académico. Cuando Administración registre una matrícula válida conforme al flujo existente y se cumpla la regla temporal, el sincronizador podrá crear el aula del grupo.

## Pruebas

`tests/Feature/CampusAulasInfraestructuraTest.php` usa exclusivamente `system_edma_testing`, la cuenta `edma_testing`, FK activas, transacciones reversibles y datos ficticios. Verifica creación/idempotencia, grupos existentes, estados, autorización, cambio de grupo, retiro, reasignación, H04, URLs directas, filtros y estado vacío.

## Inicio del Campus Docente

El punto 03 incorpora una pantalla principal exclusiva para usuarios con rol Docente. La ruta compartida `campus.inicio` conserva la vista provisional del estudiante y selecciona el dashboard docente solo cuando el actor autenticado posee ese rol activo.

`ObtenerDashboardDocenteService` parte del docente activo asociado a la persona autenticada y limita todas las consultas a `grupo_docentes.activo = true`. El resumen muestra:

- cantidad de aulas en estado `activa` dentro de las asignaciones vigentes;
- cantidad de estudiantes distintos con matrícula `activa` en esas aulas, sin duplicar a un estudiante presente en más de un grupo;
- hasta cuatro aulas relevantes, ordenadas por estado (activas primero) y por creación descendente.

Un usuario autorizado por rol que aún no posea expediente docente activo recibe el mismo dashboard en estado vacío; no obtiene datos académicos ni un permiso implícito sobre aulas.

Las relaciones de programa, nivel y período se precargan para evitar N+1. El componente Blade `components.campus.aula-card` es compartido por Inicio docente y Mis aulas. No se consultan tareas, evaluaciones, asistencia, calificaciones, archivos ni metadatos privados.

## Preparación manual solicitada para Shelsy (20-12-2026)

La prevalidación de solo lectura en `system_edma` encontró:

- estudiante 1, Shelsy Leonela Lovo Estrada (`EDMA-2026-0001`), activa y autorizada para nivel 6, A0 del programa Diplomado de Inglés para niños;
- pago aprobado 1 (`EDMA-PAG-2026-00001`) por L 700.00, con comprobante real y aún sin matrícula, asociado al período 1;
- período 1 (`EDMA-PER-2026-001`) con cierre de matrícula el 08-09-2026;
- grupos compatibles 3 y 4, ambos históricos respecto de la fecha actual, con horarios y docentes activos, pero sin aula y sin matrícula de Shelsy.

El flujo `CrearMatriculaService` exige que el pago aprobado pertenezca al único período cuya ventana de matrícula esté vigente. No existe pago aprobado de Shelsy para un período actual. Se detuvo solo la preparación de datos: no se alteraron fechas históricas, no se reasignó el pago, no se fabricó comprobante y no se crearon registros parciales. Para completar el escenario, Administración debe habilitar un período académico real y registrar/aprobar por el flujo ordinario un pago de Shelsy para ese mismo período; después podrá ejecutarse la matrícula y la creación anticipada administrativa del aula mediante el servicio existente.

## Inicio del Campus Estudiante

El punto 04 sustituye la vista provisional del estudiante por un dashboard orientado a sus aulas. `ObtenerDashboardEstudianteService` resuelve el expediente activo desde el usuario del guard `campus` y construye el conjunto autorizado exclusivamente con matrículas `activa` o `finalizada` del grupo actual.

La consulta sincroniza solo esos grupos y muestra hasta cuatro aulas, ordenadas con las activas primero. Son visibles:

- aulas `activa`;
- aulas `cerrada` mientras `acceso_estudiantes_hasta` no haya vencido.

No se muestran aulas en preparación o archivadas, matrículas retiradas/canceladas/rechazadas ni aulas de otros estudiantes. `AulaVirtualPolicy` continúa siendo la autorización final de cada acceso directo y devuelve 403 para recursos ajenos. Programa, nivel, período y asignaciones docentes se precargan; la tarjeta compartida muestra únicamente los nombres de docentes activos y evita consultas N+1.

El dashboard no incorpora estadísticas, tareas, evaluaciones, asistencia ni calendario. Un usuario sin expediente estudiantil activo o sin aulas autorizadas recibe un estado vacío sin datos académicos.

## Escenario persistente P04 en desarrollo

El 20-12-2026 se preparó en `system_edma` el escenario transaccional identificado por `PRUEBA CAMPUS P04 2026-12-20`. Se reutilizaron el programa 1, nivel 6 A0 y horarios activos; los demás registros son nuevos y están identificados como prueba.

- Período 2, `EDMA-PER-2026-002`, matrícula del 15 al 19-12-2026, clases del 20-12-2026 al 20-03-2027, estado `en_curso`.
- Grupo 6, `EDMA-GRP-2026-006`, Grupo A, lunes y miércoles 16:00–17:00; docente `EDMA-DOC-2026-0004`; aula 1 activa.
- Grupo 7, `EDMA-GRP-2026-007`, Grupo B, martes y jueves 17:00–18:00; docente `EDMA-DOC-2026-0005`; aula 2 activa.
- Matrículas activas: `EDMA-MAT-2026-00001` (Shelsy, Grupo A), `EDMA-MAT-2026-00002` (`EDMA-2026-0002`, Grupo A) y `EDMA-MAT-2026-00003` (`EDMA-2026-0003`, Grupo B).
- Pagos nuevos aprobados: `EDMA-PAG-2026-00003`, `00004` y `00005`, todos por L 700.00 y vinculados a sus matrículas.

Los pagos se registraron mediante `RegistrarPagoEstudianteService`, se aprobaron con `AprobarPagoService` y las matrículas se generaron con `CrearMatriculaService`. Sus comprobantes PNG indican de forma visible **COMPROBANTE FICTICIO DE PRUEBA — NO VÁLIDO — NO BANCARIO** y sus referencias comienzan con `PRUEBA-NO-VALIDA-P04`. La secuencia temporal se ejecutó con reloj controlado: pagos/matrículas el 18-12, cierre el 19-12 y activación el 20-12. La sincronización automática creó ambas aulas.

Los pagos históricos 1 y 2 de Shelsy conservaron período, matrícula, estado y fecha de actualización. Su usuario y contraseña tampoco fueron modificados. Las cuatro cuentas nuevas requieren cambio de contraseña temporal en el primer acceso; las contraseñas no se almacenan en esta documentación.
