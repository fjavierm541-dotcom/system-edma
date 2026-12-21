# Organización funcional de secciones del aula

**Estado:** implementado para revisión el 20-12-2026. Alcance exclusivo de navegación interior y administración de `aula_secciones`; no habilita recursos ni módulos posteriores.

## Navegación interior

La vista del aula conserva el encabezado académico real y añade navegación horizontal contextual:

- **Inicio:** resumen académico del aula.
- **Contenidos:** listado y administración de secciones.
- **Asignaciones, Calificaciones, Asistencia y Foros:** se muestran como destinos próximos no interactivos; no existen rutas funcionales para estos módulos en esta etapa.

El componente `components.campus.aula-encabezado` centraliza programa, nivel, grupo, período, estado, retorno a Mis aulas y navegación. En celular la barra admite desplazamiento horizontal sin desbordar la página.

## Reglas de secciones

`GestionarSeccionesAulaService` ejecuta todas las mutaciones dentro de transacciones. El orden de bloqueo es aula y luego secciones de esa aula.

- Crear: agrega al final y siempre inicia en estado `borrador`.
- Editar: permite título y descripción.
- Visibilidad: utiliza exclusivamente `borrador` y `publicada`.
- Reordenar: exige el conjunto exacto de IDs actuales, sin duplicados, y persiste órdenes consecutivos positivos.
- Eliminar: solo permite eliminación física cuando no existe ningún `aula_contenido`, incluido contenido eliminado lógicamente mediante `withTrashed()`.

La sección institucional **Información general** conserva título, estado `publicada`, orden 1 y existencia física. Su descripción sí es editable. Esta protección evita que el inicializador idempotente cree una segunda sección al no encontrar el título institucional.

## Autorización y estados

Cada ruta usa el usuario del guard `campus` y `AulaVirtualPolicy`.

- Docente con asignación activa: administra secciones únicamente si el aula está en `preparacion` o `activa`.
- Aula `cerrada`: docente y estudiante autorizados pueden consultar según las reglas del aula, sin modificar secciones.
- Aula `archivada`: solo consulta docente histórica H04 autorizada; no permite administración.
- Estudiante: consulta únicamente secciones `publicada`, en el orden docente, sin menús ni acciones administrativas.
- Docentes ajenos, estudiantes ajenos y secciones enviadas bajo el ID de otra aula reciben 403 o 404 según corresponda.

Los servicios vuelven a comprobar el estado con la fila del aula bloqueada para evitar que una transición concurrente permita una edición tardía. No se consultan ni exponen archivos, vínculos o metadatos privados; H05 permanece fuera de este alcance.

## Rutas

| Método | Ruta | Nombre | Uso |
|---|---|---|---|
| GET | `/campus-edma/aulas/{aula}/contenidos` | `campus.aulas.contenidos` | Consulta autorizada de secciones |
| POST | `/campus-edma/aulas/{aula}/secciones` | `campus.aulas.secciones.store` | Crear sección |
| PUT | `/campus-edma/aulas/{aula}/secciones/reordenar` | `campus.aulas.secciones.reordenar` | Persistir orden completo |
| PUT | `/campus-edma/aulas/{aula}/secciones/{seccion}` | `campus.aulas.secciones.update` | Editar título/descripcion |
| PATCH | `/campus-edma/aulas/{aula}/secciones/{seccion}/estado` | `campus.aulas.secciones.estado` | Publicar u ocultar |
| DELETE | `/campus-edma/aulas/{aula}/secciones/{seccion}` | `campus.aulas.secciones.destroy` | Eliminar sección vacía |

## Escenario visual P04/P05

Se prepararon persistentemente en `system_edma`, mediante el servicio funcional, las siguientes secciones identificables:

- Aula 1 / Grupo A: Información general (ID 1, publicada), `PRUEBA P05 - Unidad 1` (ID 3, publicada) y `PRUEBA P05 - Borrador docente` (ID 4, borrador).
- Aula 2 / Grupo B: Información general (ID 2, publicada) y `PRUEBA P05 - Unidad 2` (ID 5, publicada).

El docente del Grupo A puede verificar ambas secciones P05; Shelsy y `EDMA-2026-0002` ven únicamente Información general y Unidad 1. El borrador no se presenta al estudiante. Los usuarios del Grupo B ven únicamente las secciones del aula 2.

## Pruebas automatizadas

`CampusAulasInfraestructuraTest` valida en `system_edma_testing`, mediante transacciones reversibles:

- creación, edición, publicación y ocultamiento;
- orden exacto y protección de la primera sección;
- eliminación vacía y rechazo cuando existe contenido histórico;
- protección de Información general;
- estudiante sin acciones ni borradores;
- docentes ajenos, URL cruzada entre aulas y aislamiento estudiantil;
- consulta sin edición en aula cerrada;
- consulta histórica H04 sin edición en aula archivada.

No se implementaron materiales, archivos, tareas, evaluaciones, calificaciones, asistencia ni foros.
