# Paquete de documentación Campus EDMA
Versión 2026-12-17-r1. **No es un instalador ni contiene migraciones PHP ejecutables.** Sirve como contrato para Codex en la implementación posterior. No modifica ninguna base de datos ni repositorio al descargar.

## Instalación inicial (Windows / Laragon)
1. Extraer ZIP en una carpeta temporal (no directamente sobre el repositorio). Abrir C:\laragon\www\system-edma en VS Code o el entorno Codex correspondiente.
2. Copiar AGENTS-CAMPUS.md y la carpeta docs/ al proyecto conservando su estructura. Si existen archivos del mismo nombre, comparar y fusionar; no sobrescribir sin revisar. Los nombres especializados DECISIONES-CAMPUS.md y ANALISIS-FUNCIONAL-CAMPUS.md evitan sustituir documentos generales que puedas tener. Si ya existe AGENTS.md en la raíz, conservarlo: Codex deberá añadir el anexo. El archivo de este paquete NO se llama AGENTS.md para evitar sobrescribir instrucciones existentes.
3. Abrir Codex dentro de la raíz del proyecto. Copiar Prompt 0 de docs/campus/10-PROMPTS-CODEX.md. Solicitar primero diagnóstico de repo, no migraciones.
4. Tras revisar respuesta y discrepancias, utilizar Prompt 1 para crear bloque A (4 migraciones nuevas y modelos) **sin ejecutar migraciones todavía**. Repetir por bloques después de validar cada resultado.
5. Compartir aquí resultados y dudas. Antes de ejecutar en datos actuales, respaldar en MySQL Workbench y probar en otra base aislada. No usar migrate:fresh. Los archivos no se sincronizan automáticamente con las conversaciones de ChatGPT, mantener los cambios aprobados en documentación local y registro 07.

## Contenido
- AGENTS-CAMPUS.md: anexo para AGENTS.md.
- docs/DECISIONES-CAMPUS.md: decisiones aprobadas Campus.
- docs/ANALISIS-FUNCIONAL-CAMPUS.md: resumen de alcance; original del análisis funcional sigue siendo referencia.
- docs/campus/00-ARQUITECTURA.md: integración y convenciones.
- docs/campus/01..07: los siete diccionarios de tablas con reglas, tipos, nullable, default, FK, unicidad, índices y modelos.
- docs/campus/08-PLAN-IMPLEMENTACION.md: orden exacto de 43 migraciones, fases y criterios de prueba.
- docs/campus/09-ESQUEMA.json: contrato legible por máquina (42 tablas, 417 columnas, 90 FK; además columna en periodos_academicos).
- docs/campus/10-PROMPTS-CODEX.md: instrucciones listas para copiar, sin ejecutar cambios de base de datos.

## Verificación y límite
El paquete se comprobó contra el respaldo de estructura compartido (40 tablas, MySQL 8.0.30). Verificación estática de nombres, referencias, dependencias, recuentos y claves/índices. No se ha conectado al Laravel de tu computadora, creado tablas, ejecutado migraciones ni validado errores reales MySQL. El conteo anterior de Bloque E se corrige a 144 columnas sin nuevos campos fuera de los aprobados; los nombres de índices y tamaños no definidos se concretaron para implementar y deberán contrastarse con el repo.
