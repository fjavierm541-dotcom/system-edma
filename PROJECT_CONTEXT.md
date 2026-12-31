# System EDMA

## Identidad técnica

- Nombre técnico: System EDMA
- Repositorio: system-edma
- Carpeta Laravel: system-edma
- Base de datos: system_edma
- Institución: Edumerican Academy Honduras

## Servicios visibles

- Edumerican Academy: sitio web institucional
- EDMA Portal: portal académico y administrativo para estudiantes
- EDMA Campus: aula virtual

## Inventario general

### 30 de diciembre de 2026 · Seguridad de sesiones

Ampliación estructural P01.3-B aplicada en `system_edma` mediante las tres migraciones autorizadas del lote 11. [Diccionario, restricciones y reversión](docs/PORTAL-P01.3-B-DISENO-BD.md) · [Transición funcional pendiente](docs/PORTAL-P01.3-B.md).

| Indicador | Antes | Después |
| --- | ---: | ---: |
| Tablas, incluida migrations | 83 | 84 |
| Migraciones registradas | 88 | 91 |
| Columnas | 882 | 887 |
| Claves foráneas | 157 | 157 |
| Migraciones pendientes | 3 | 0 |

Se incorporaron users.version_sesion, roles.version_autorizacion y la tabla vinculos_sesion. Se conservan role_user y los registros preexistentes. En testing se superaron tres pruebas estructurales con 104 aserciones. La revocación funcional aún no está implementada. Requiere una transición coordinada de Portal y Campus con pruebas independientes de concurrencia, rotación y reautenticación.

### 28 de diciembre de 2026 · Bolsa de Talento

El 28 de diciembre de 2026 se verificó en `system_edma` la incorporación de la [Bolsa de Talento](docs/BOLSA-DE-TALENTO.md) a la estructura de la web institucional.

| Indicador | Antes | Después |
|---|---:|---:|
| Tablas, incluida `migrations` | 82 | 83 |
| Migraciones registradas | 87 | 88 |
| Columnas | 859 | 882 |
| Claves foráneas | 155 | 157 |
| Migraciones pendientes | 1 | 0 |

La nueva tabla `postulaciones_laborales` pertenece a la web institucional. El Campus conserva sus 42 tablas y su diccionario específico.

## Tecnologías

- Laravel 10
- PHP
- MySQL
- Bootstrap 5
- JavaScript
- HTML5
- Vite

## Reglas generales

- El Documento de Análisis Funcional es la referencia principal.
- Inscripción y matrícula son procesos diferentes.
- No se deben eliminar registros históricos académicos.
- El sistema debe aplicar control de acceso mediante roles y permisos.
- Las modificaciones de base de datos deberán realizarse mediante migraciones.
- No utilizar migrate:fresh cuando el sistema contenga información real.
