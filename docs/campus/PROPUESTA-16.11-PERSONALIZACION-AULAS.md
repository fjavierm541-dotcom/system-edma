# Propuesta estructural — 16.11 Personalización visual de aulas

Fecha: 21-12-2026. **Pendiente de aprobación en Diseño de Base de Datos.**

## Hallazgo

`aulas_virtuales` contiene los atributos de identidad y ciclo de vida del aula. No existen columnas de portada, color o imagen personalizada. `aula_archivos` centraliza los metadatos privados, pero no existe un vínculo directo de portada con el aula. `aula_archivos_vinculos` pertenece a contenidos y no es aplicable a esta configuración visual.

Actualmente `aula-card.blade.php` selecciona `program-kids.jpg` o `program-adults.jpg` por segmento académico y utiliza una alternativa institucional para los demás segmentos. El encabezado interior también es un componente compartido.

Se verificó el esquema real mediante consultas de solo lectura en `system_edma_testing` con la cuenta `edma_testing`, claves foráneas activas y acceso denegado a `system_edma`. Las columnas coinciden con el modelo, las migraciones y el inventario aprobado.

## Cambio propuesto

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

La propuesta está documentada para revisión estructural. El esquema vigente no ha sido modificado y no se ha iniciado la implementación de la interfaz ni de los servicios de personalización.
