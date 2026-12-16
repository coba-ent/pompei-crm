# Implementation Plan: Resolver una conversación

**Spec**: [spec.md](spec.md) | **Date**: 2026-12-16

## Decisiones

- Nuevo valor `resuelta` en `ml_conversaciones.estado` (es texto) y tres columnas: `resuelta_en`, `resuelta_por`,
  `resuelta_mensaje_id`. El estado se recalcula con cada lectura de Mercado Libre, así que hace falta recordar hasta qué
  mensaje vale: si el último sigue siendo ése, sigue resuelta; si hay otro, decide quién habló último.
- `PATCH mensajeria/{conversacion}/estado` con `estado` (`resuelta` | `pendiente`) y `ultimo_mensaje_id`. Si el último
  mensaje ya no es ése, 409. La conversación se bloquea mientras se cambia.
- Pendientes, campanita, título y relectura usan el scope `pendientes`: la excluyen sin cambios. El filtro Respondidas
  ya incluye todo lo que no está pendiente.

## Constitution Check

Documentación en el mismo cambio ✅ · spec-driven ✅ · no toca lo fiscal ✅ · tests ✅ · Laravel y español ✅ · AJAX, toast
sólo por la acción propia ✅ · módulo sin informe de Contagram, diseño propio ✅
