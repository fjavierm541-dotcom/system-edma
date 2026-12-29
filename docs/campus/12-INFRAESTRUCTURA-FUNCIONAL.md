# Infraestructura, acceso y administración de aulas virtuales

**Estado:** implementado para revisión el 20-12-2026. Alcance limitado a creación, ciclo de vida, autorización, listado y vista interior inicial.

## Creación automática

`CrearAulaVirtualService` crea una única aula por grupo dentro de una transacción. Bloquea primero el grupo y conserva la restricción `uq_c01_01`. Desde el ajuste aprobado el 21-12-2026, acepta una asignación docente activa, con docente, empleado, usuario y rol habilitados, en grupo válido, incluso antes de finalizar matrícula y sin estudiantes. Se conserva la creación por cierre de matrícula con matrícula activa. La creación incluye la sección publicada **Información general**. Las llamadas repetidas devuelven la misma aula y completan la sección inicial si falta.

`SincronizarAulasVirtualesService` descubre grupos elegibles anteriores y nuevos. Se ejecuta:

- diariamente a las 00:15 mediante `campus:sincronizar-aulas`;
- al consultar Mis aulas, limitado a los grupos vigentes del usuario autenticado.

El alta, actualización y reactivación de asignaciones docentes invocan el servicio en la misma transacción; el sincronizador recupera grupos preexistentes. La falta de cierre configurado o de matrícula activa impide activar el aula, pero permite su preparación por docentes autorizados. Los grupos cancelados quedan excluidos de la creación. La creación anticipada administrativa sigue disponible como parámetro explícito excepcional.

## Ciclo de vida

`GestionarCicloVidaAulaService` aplica transiciones monotónicas:

1. `preparacion`: hasta que se cumplan inicio del grupo, cierre de matrícula y matrícula activa. Docentes vigentes pueden preparar y publicar contenido; estudiantes carecen de acceso y no se registran calificaciones ni asistencia durante esta etapa.
2. `activa`: desde el inicio del grupo, una vez concluido el plazo de matrícula y con al menos una matrícula activa, hasta el último día de clases inclusive.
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

**Validación del ajuste del 21-12-2026:** 13 pruebas focalizadas, 614 aserciones satisfactorias. Incluyen asignación y reasignación desde las rutas del Portal, preparación sin matrículas, publicación de secciones, materiales, anuncios, tareas y evaluaciones, bloqueo de acceso y entrega/ intento estudiantil anticipado, activación posterior y regresiones de los estados históricos, calificaciones, asistencia, foros y archivos privados.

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

## Importación de contenidos — 21-12-2026

Desde Contenidos, el docente autorizado puede buscar un aula de origen, previsualizar sus secciones y bloques, elegir contenidos individuales, categorías o la importación completa y confirmar en un modal. Las rutas nombradas `campus.aulas.contenidos.importar` (GET) y `campus.aulas.contenidos.importar.store` (POST) aplican `AulaVirtualPolicy` al destino y autorización docente de consulta al origen, incluida la consulta histórica H04.

`ImportarContenidoAulaService` bloquea ambas aulas en orden de ID, copia únicamente las relaciones pedagógicas seleccionadas, incluye secciones y bloques dependientes, evita duplicar Información general y agrega sufijos a otros títulos en conflicto. Todo contenido importado queda en borrador y las fechas se trasladan según el inicio de ambos grupos. Los archivos se validan con el servicio privado existente y se copian a rutas nuevas del destino; si falla una operación, se revierten registros y se retiran exclusivamente los archivos nuevos de esa importación. Una confirmación cifrada de dos horas y una reserva de caché de un día evitan repetir la misma solicitud. Se conserva la configuración de caché compartida por los procesos del entorno.

Se copian preguntas y opciones como nuevas identidades y versiones, estímulos, modalidades de tareas, actividades, bloques y estructura de foros. El constructor habitual permite editar las preguntas importadas con sus archivos. Las preguntas heredadas con estímulos compartidos, archivos en opciones o enlaces externos conservan sus vínculos; permiten revisar y editar la configuración de la evaluación, mientras la edición detallada de esos recursos especiales continúa pendiente. Los archivos de opciones se autorizan por pregunta, evaluación, aula y, para estudiantes, intento vigente y opción de su instantánea.

Validación en `system_edma_testing`: 6 pruebas focalizadas, 447 aserciones satisfactorias. Incluyen importación parcial, por categoría y completa, archivos y multimedia, edición posterior, origen archivado, aislamiento, repetición de confirmación, reversión por archivo alterado, exclusión del historial y regresiones de evaluación. No se modificó el esquema.

## Personalización visual de aulas (16.11) — 22-12-2026

`GestionarPortadaAulaService` centraliza la apariencia automática, cuatro portadas institucionales locales, ocho colores de paleta y una imagen personalizada. El encabezado compartido ofrece el modal Personalizar aula, con previsualización y selección actual. Las tarjetas compartidas de Inicio y Mis aulas y el encabezado resuelven la misma configuración; una imagen ausente recupera la presentación predeterminada. La importación de contenidos conserva la portada del destino.

Las rutas `campus.aulas.portada.update` (PUT) y `campus.aulas.portada.archivo` (GET) aplican `AulaVirtualPolicy`, respectivamente gestión pedagógica vigente y lectura contextual. La carga admite JPEG, PNG y WebP hasta 3 MiB; valida MIME real, extensión, decodificación y dimensiones de 320 × 120 a 4096 × 2560 píxeles (hasta 10 Mi píxeles). La imagen se almacena mediante el servicio privado, bajo `campus/{aula}/portadas/`, con identificador y ruta nuevos. La sustitución bloquea grupo y aula y actualiza los tres campos en una sola transacción; la limpieza verifica todas las referencias, incluida `aulasComoPortada`, antes de eliminar archivos. H05 conserva respuestas privadas, sin rutas internas ni acceso a portadas ajenas.

Validación: 6 pruebas focalizadas y 486 aserciones satisfactorias en `system_edma_testing`, incluidas las regresiones de importación, recursos, tareas y evaluaciones. Compilación Vite correcta y revisión en Chrome de vistas reales renderizadas con datos ficticios, en escritorio de 1365 px y celular de 390 px, incluida la selección en el modal y la carga de imágenes institucionales. El esquema permanece vigente.

## Supervisión administrativa (16.12) — 22-12-2026

La opción Aulas virtuales del apartado Gestión académica del Portal utiliza las rutas `portal.aulas-virtuales.index`, `portal.aulas-virtuales.show` y `portal.aulas-virtuales.sincronizar` (POST). `AulaVirtualAdminController` exige usuario activo del guard `web` con rol Administrador activo. El listado pagina 15 aulas, permite buscar y filtrar por período, programa, nivel, docente vigente o histórico y estado, y calcula el resumen institucional por estados. Los estudiantes activos se cuentan como estudiantes distintos con matrícula activa vigente.

El detalle aplica H04 mediante relaciones históricas autorizadas, muestra datos del grupo, fechas, asignaciones, cantidades de contenido y catálogo/color de portada. Una imagen personalizada se identifica por su modalidad privada, sin cargar ni exponer archivos o metadatos. El acceso al grupo existente está disponible si no fue eliminado lógicamente. Los grupos con docente activo sin aula se identifican y se señala si cumplen las condiciones de sincronización. La operación administrativa utiliza `SincronizarAulasVirtualesService` con las reglas académicas existentes y contabiliza las transiciones realizadas durante la creación/sincronización. Las consultas GET no sincronizan ni cambian estados. No hay operaciones pedagógicas ni transferencias de sesión a Campus.

Validación focalizada en `system_edma_testing`: 9 pruebas, 541 aserciones satisfactorias. Incluye renderizado de Portal y Campus, búsqueda, filtros, paginación, estados, H04/H05, sincronización e idempotencia, denegación de operaciones por rol y regresión de creación, reasignación, evaluación y constructor. La denominación general visible es Evaluaciones; no se alteró el esquema.
