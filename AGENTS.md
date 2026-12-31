# Anexo de instrucciones para AGENTS.md — Campus EDMA

## Proyecto
- Sistema Académico EDMA, Laravel/PHP, MySQL/InnoDB, Bootstrap 5, JavaScript y HTML5. Mantener versión real de Laravel/PHP y convenciones existentes.
- Leer docs/campus/00-ARQUITECTURA.md, docs/campus/08-PLAN-IMPLEMENTACION.md y el documento del bloque solicitado para cambios del Campus. El JSON 09-ESQUEMA.json es inventario estructurado de los mismos campos y relaciones. Si no coinciden, detenerse y señalar la discrepancia en vez de inventar.
- Consultar docs/DECISIONES-CAMPUS.md y docs/ANALISIS-FUNCIONAL-CAMPUS.md según tarea; el primero incluye decisiones posteriores al documento funcional original. No extender el alcance sin autorización.
- Mantener español y términos de interfaz aprobados; tablas y campos exactamente como el diccionario. Configuración horaria según proyecto; verificar antes de convertir fechas.
- Revisar primero el código, modelos, migraciones y permisos reales. No reemplazar migraciones históricas ejecutadas ni tablas existentes. Si hay conflicto con estructura real, informar y pedir decisión.

## Seguridad y datos (obligatorio)
- No ejecutar migrate:fresh, migrate:refresh, migrate:reset, db:wipe, DROP, TRUNCATE ni operaciones destructivas sobre los datos actuales. No ejecutar migraciones sobre system_edma, seeders, rollback ni pruebas con riesgo de modificar datos hasta autorización expresa y respaldo. No cambiar .env ni mostrar credenciales.
- Usar conexión de prueba MySQL aislada, expresamente verificada (otra base; nunca la de trabajo). Verificar configuración de PHPUnit/testing y traits como RefreshDatabase/DatabaseMigrations antes de ejecutar tests. No usar base productiva para tests. No desactivar FK para ocultar fallos.
- Usar la cuenta local exclusiva `edma_testing` sobre `system_edma_testing` para pruebas. Validar SELECT DATABASE(), CURRENT_USER() y la denegación de acceso a system_edma antes de pruebas con escritura; verificar configuración efectiva y ejecutar pruebas específicas con datos ficticios en transacciones reversibles, sin reconstruir el esquema ni modificar registros preexistentes. Conservar `.env.testing` excluido del control de versiones.
- Claves nuevas BIGINT UNSIGNED, FK explícitas y cortas, RESTRICT al borrar, CASCADE al actualizar. Respetar índices únicos y nombres; no duplicar índices. Checks locales compatibles con la versión; integridad cruzada con servicios transaccionales y permisos. No relajar integridad ante error.
- Archivos privados por contexto, rutas inmutables, validar tipo/tamaño, sin exponer claves de respuesta ni datos propios de otros estudiantes. No borrar evidencias, auditorías ni registros publicados.
- H04: implementar y probar las consultas históricas autorizadas que requieran `withTrashed()`, preservando la pertenencia histórica y los permisos de acceso. H05: proteger los metadatos privados de archivos mediante recursos, respuestas controladas y políticas de autorización antes de exponer información del Campus.
- Guardado/entrega de intentos debe validar servidor, tiempo, pertenencia, estado y concurrencia en transacción. Solo temporizador general de evaluación.
- Nunca sincronizar automáticamente Campus con calificaciones_finales, nunca calcular puntos de asistencia automáticamente.

## Seguridad de sesiones de Portal y Campus · 30 de diciembre de 2026

- La ampliación P01.3-B es estructural. Para cambios funcionales de sesión consultar docs/PORTAL-P01.3-B.md y docs/PORTAL-P01.3-B-DISENO-BD.md. Coordinar ambos guards y verificar de forma independiente concurrencia, rotación y reautenticación antes de activar la revocación.
- Preservar la independencia de identidades y los vencimientos al rotar el identificador físico compartido. Mantener un vínculo por guard autenticado. No registrar secretos, huellas ni identificadores en claro. No reconstruir vínculos revocados desde solicitudes ordinarias ni habilitar Remember Me sin una política compatible.

## Flujo
- Un bloque por tarea, si no se pide otra cosa. Presentar plan/archivos esperados, implementación, revisión de diff y resultado (incluyendo pruebas no ejecutadas). No desarrollar interfaces/controladores fuera de alcance en fase de esquema.
- Asegurar rollback reversible del esquema en una base de pruebas; down de nueva tabla es destructivo para sus propios datos y no se ejecuta en base real sin aprobación. Las migraciones de schema no deberán contener eliminación o reescritura de datos antiguos.
- No hacer commit/push ni desplegar salvo autorización. Preservar cambios del usuario.
- Cuando se apruebe un cambio nuevo, actualizar solo docs afectados y DECISIONES-CAMPUS.md con fecha y decisión; si no hay aprobación, registrar propuesta aparte, no presentarla como regla. Mantener correspondencia Markdown/JSON. No reescribir el registro histórico. Respetar las demás instrucciones ya existentes de AGENTS.md.
