# Checklist: seguridad del envío automático de preguntas

**Purpose**: validar que los requisitos del envío sin intervención humana estén completos y sin ambigüedad
**Created**: 2026-12-18
**Feature**: [spec.md](../spec.md)

## Requirement Completeness

- [x] CHK001 ¿Está definido exactamente qué sugerencias salen solas (sólo preguntas con respuesta encontrada)? [Spec §FR-002]
- [x] CHK002 ¿Están listadas todas las comprobaciones previas al envío? [Spec §FR-003]
- [x] CHK003 ¿Se define qué pasa con lo que estaba en camino al apagar? [Spec §US1-4, Edge Cases]
- [x] CHK004 ¿Se define que lo anterior al prendido no sale? [Spec §FR-003, Edge Cases]
- [x] CHK005 ¿Se define el comportamiento con el bot apagado y el interruptor prendido? [Spec §FR-002, Edge Cases]

## Requirement Clarity

- [x] CHK006 ¿Está cuantificado el tope (100/día) y su independencia del tope de la 131? [Spec §FR-009]
- [x] CHK007 ¿Está cuantificado el criterio del informe (≥ 15 medidas, ≥ 95 %)? [Spec §FR-007]
- [x] CHK008 ¿Está claro que el informe sólo advierte y no bloquea? [Spec §FR-007]

## Requirement Consistency

- [x] CHK009 ¿La convivencia con la 131 evita dos respuestas en la misma pregunta? [Spec §FR-006, SC-002]
- [x] CHK010 ¿La etiqueta de la bandeja es la misma para todo lo automático? [Spec §FR-011]
- [x] CHK011 ¿Post-venta queda explícitamente fuera? [Spec §US3-7, Out of Scope]

## Exception Flows

- [x] CHK012 ¿Se define la falla de Mercado Libre al enviar y al consultar la pregunta? [Spec §FR-010, US3-6]
- [x] CHK013 ¿Se define que no hay reintento? [Spec §FR-010]
- [x] CHK014 ¿Se define que la IA caída no produce envío? [Edge Cases]

## Non-Functional

- [x] CHK015 ¿Se exige que los logs no tengan textos de compradores? [Spec §FR-014]
- [x] CHK016 ¿Están definidos permisos (sólo administradores) y registro de quién/cuándo? [Spec §FR-008]
- [x] CHK017 ¿Está definido el estado al desplegar (apagado)? [Spec §FR-015]
- [x] CHK018 ¿Hay un objetivo medible de demora? [Spec §SC-003]
