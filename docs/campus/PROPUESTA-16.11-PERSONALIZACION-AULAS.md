# Propuesta estructural — 16.11 Personalización visual de aulas

Fecha de propuesta: 21-12-2026. **Diseño aprobado y migración aplicada en `system_edma_testing` y `system_edma` el 22-12-2026.** La aprobación posterior que figura al final sustituye las restricciones de la propuesta original.

## Hallazgo

`aulas_virtuales` contiene los atributos de identidad y ciclo de vida del aula. No existen columnas de portada, color o imagen personalizada. `aula_archivos` centraliza los metadatos privados, pero no existe un vínculo directo de portada con el aula. `aula_archivos_vinculos` pertenece a contenidos y no es aplicable a esta configuración visual.

Actualmente `aula-card.blade.php` selecciona `program-kids.jpg` o `program-adults.jpg` por segmento académico y utiliza una alternativa institucional para los demás segmentos. El encabezado interior también es un componente compartido.

Se verificó el esquema real mediante consultas de solo lectura en `system_edma_testing` con la cuenta `edma_testing`, claves foráneas activas y acceso denegado a `system_edma`. Las columnas coinciden con el modelo, las migraciones y el inventario aprobado.

## Cambio propuesto inicialmente (21-12-2026)

Una migración incremental sobre `aulas_virtuales` con tres columnas opcionales. No se requieren tablas adicionales.

| Columna | Tipo MySQL | NULL | Predeterminado | Finalidad |
|---|---|---|---|---|
| `portada_clave` | VARCHAR(50) | Sí | NULL | Clave estable de una portada institucional admitida |
| `portada_color` | CHAR(7) | Sí | NULL | Color de la paleta institucional en formato `#RRGGBB` |
| `portada_archivo_id` | BIGINT UNSIGNED | Sí | NULL | Referencia al archivo privado de una imagen personalizada |

- FK propuesta `fk_c01_02`: `portada_archivo_id` → `aula_archivos.id`, ON DELETE RESTRICT, ON UPDATE CASCADE.
- UNIQUE `uq_c01_02` sobre `portada_archivo_id`: una imagen de portada se registra para un aula concreta. MySQL permite varios valores NULL en el índice y este cubre la FK.
- Las tres columnas NULL indican apariencia automática, incluida la restauración. Para una personalización se admite exactamente una columna con valor. El servicio transaccional debe validar la exclusividad al guardar y limpiar los otros dos campos en la misma operación. Esta validación evita restricciones CHECK incompatibles con acciones referenciales sobre la FK.
- `portada_clave` corresponde a un catálogo local de claves permitidas, con resolución de imágenes en código. `portada_color` se valida contra la paleta permitida. El modo de presentación se deriva de los campos, por lo que no se precisa una columna adicional.

## Integridad y protección de archivos

- Reutilizar `aula_archivos` y sus metadatos existentes. La carga comprobará formato, MIME real, tamaño y dimensiones; la imagen se vinculará al aula concreta con una ruta privada nueva. Las dimensiones se validarán durante la carga.
- La autorización de actualización seguirá la regla de gestión pedagógica de `AulaVirtualPolicy` para docentes vigentes de aulas en preparación o activas. La consulta de la portada seguirá la política de lectura del aula, incluidos los límites históricos H04 y las descargas contextuales H05.
- La sustitución y restauración deberán bloquear el aula durante la actualización de referencias, preservar el archivo anterior hasta confirmar la transacción y revisar que no esté usado por otros recursos antes de retirarlo. El servicio de limpieza de huérfanos deberá reconocer la nueva relación de portada antes de habilitarla.
- Los registros existentes recibirán NULL en las tres columnas y continuarán usando la presentación actual. La propuesta no introduce cambios en grupos, matrículas, contenido académico ni calificaciones.

## Verificación posterior a la aprobación

Validar en `system_edma_testing` persistencia y exclusividad de los tres modos, recuperación de la apariencia automática, sustitución de archivos, aislamiento, acceso por rol y estado del aula y renderizado en los componentes compartidos.

## Diseño aprobado y validación estructural (22-12-2026)

Se aprobó una única migración incremental `2026_12_22_000044_add_portadas_to_aulas_virtuales_table.php` con las tres columnas indicadas, `ix_fk_c01_02` no único, `fk_c01_02` con acciones NO ACTION predeterminadas al eliminar y actualizar, y `ck_c01_01` para admitir un máximo de una columna de portada no nula. Esta decisión sustituye el índice UNIQUE y las acciones referenciales planteados originalmente. Se añadieron `AulaVirtual::portadaArchivo()` y `AulaArchivo::aulasComoPortada()`.

MySQL 8.0.30 aceptó la migración en `system_edma_testing` mediante `edma_testing`; se verificaron las restricciones y 2 pruebas focalizadas con 95 aserciones satisfactorias. Los recuentos son 82 tablas, 87 migraciones, 13 columnas de aula, 420 columnas del Campus, 91 FK, 89 índices secundarios no únicos y 67 CHECK. Existen además 29 índices secundarios únicos. La base de pruebas tenía cero aulas persistentes antes y después de la validación.

## Aplicación en desarrollo (22-12-2026)

Con autorización expresa, conexión confirmada a `system_edma` y respaldo previo `storage/app/backups/system_edma-antes-16.11-20261222-113320.sql`, se ejecutó exclusivamente la migración #44. `migrate:status` confirmó que era la única pendiente y después no quedaron migraciones pendientes. Los recuentos estructurales coinciden con los de pruebas. Se conservan las 82 tablas y los recuentos de datos (solo aumentó `migrations`); las dos aulas preexistentes mantienen sus diez atributos originales y los tres campos nuevos en NULL. Se verificó la integridad de los archivos de entorno por SHA-256. El inventario definitivo se actualizó.

La implementación funcional de la personalización, incluidas las validaciones, las descargas contextuales H05 y la comprobación de relaciones de portada al limpiar huérfanos, continúa pendiente.

## Implementación funcional (22-12-2026)

Se habilitaron las cuatro modalidades mediante el modal del encabezado, el catálogo local, la resolución compartida en tarjetas y las rutas contextuales privadas. Se implementaron las validaciones de imagen (JPEG, PNG, WebP, hasta 3 MiB, dimensiones y MIME real), la gestión transaccional y la comprobación de referencias de portada en el servicio de limpieza. La importación de contenidos conserva la apariencia del destino. Se verificaron 6 pruebas, 486 aserciones y el renderizado en Chrome de escritorio y móvil. La estructura aprobada permanece vigente.
