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
