# Checklist: tiempo real, datos del panel e integración con ML

**Purpose**: validar que los requisitos de la spec 124 estén completos y sin ambigüedad antes de tasks
**Created**: 2026-12-14
**Feature**: [spec.md](../spec.md)

## Tiempo real

- [x] CHK001 ¿Está cuantificado "tiempo real" con un tope medible? [Clarity, Spec §FR-005b, §SC-001]
- [x] CHK002 ¿Se define desde qué momento corre ese tope (guardado en el CRM, no fecha en ML)? [Clarity, Spec §FR-005b]
- [x] CHK003 ¿Está especificado qué pasa con el texto que se está escribiendo al llegar un mensaje? [Coverage, Spec §FR-005b, US1 esc. 2]
- [x] CHK004 ¿Se define cómo se entera quien está en otra pestaña? [Completeness, Spec §FR-005c]
- [x] CHK005 ¿Se cubren los cambios de estado (no sólo mensajes nuevos)? [Coverage, Spec §FR-005b]

## Estado de las conversaciones

- [x] CHK006 ¿Están definidas las reglas de Pendiente / Respondida / Cerrada sin depender de dónde se contestó? [Clarity, Spec §FR-004]
- [x] CHK007 ¿Se especifica que las respuestas del asistente automático también cuentan? [Coverage, US1 esc. 3]
- [x] CHK008 ¿Está cubierto el reintento de notificaciones sin duplicar? [Edge Case, Spec §Edge Cases]

## Panel de la venta / producto

- [x] CHK009 ¿Están enumerados todos los datos del panel de venta? [Completeness, Spec §FR-008]
- [x] CHK010 ¿Se definen los casos sin venta, sin orden sincronizada y con pack de varias órdenes? [Coverage, Spec §FR-009–FR-011]
- [x] CHK011 ¿Se define el comportamiento si ML no responde al consultar el envío? [Exception Flow, Spec §FR-012]
- [x] CHK012 ¿Está acotada la cantidad de compras anteriores y su orden? [Clarity, Spec §FR-013]
- [x] CHK013 ¿Se define qué se muestra si la publicación no está vinculada? [Edge Case, Spec §FR-014]

## Integración con ML

- [x] CHK014 ¿Se exige no marcar como leído en ML, tanto en recepción como en importación? [Completeness, Spec §FR-005, §SC-006]
- [x] CHK015 ¿Se contempla la conversación mediada por el agente de ML al contestar? [Coverage, Spec §FR-016]
- [x] CHK016 ¿La importación es idempotente y medible? [Measurability, Spec §FR-017, §SC-005]
- [x] CHK017 ¿Se define qué pasa con la cuenta desconectada o el token vencido? [Exception Flow, Spec §Edge Cases]

## Alcance

- [x] CHK018 ¿Está explícito lo que queda fuera (respuesta automática, IA, avisos, adjuntos, reclamos)? [Scope, Spec §Assumptions]
- [x] CHK019 ¿Se define que la IA queda oculta y bajo qué condición vuelve? [Clarity, Spec §FR-006]
- [x] CHK020 ¿Se define quién ve y quién contesta? [Completeness, Spec §Clarifications, US1 esc. 6]

## Notes

- Todos los ítems pasan con la spec actual; ninguno requirió cambios adicionales.
