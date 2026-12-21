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
