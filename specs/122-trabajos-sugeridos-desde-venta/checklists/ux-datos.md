# Checklist de calidad de requisitos: sugerencias y vínculo de trabajos

**Purpose**: Validar que los requisitos estén completos, claros y sin contradicciones antes de implementar
**Created**: 2026-12-10
**Audiencia**: revisor, antes de `implement` · **Profundidad**: estándar
**Feature**: [spec.md](../spec.md)

## Requirement Completeness

- [x] CHK001 - ¿Están definidos todos los puntos de entrada donde se sugiere (detalle de venta, sumar ventas en alta, Nueva Venta)? [Completeness, Spec §FR-004, §FR-005]
- [x] CHK002 - ¿Está definido qué pasa al editar una planificación guardada? [Completeness, Spec §FR-007]
- [x] CHK003 - ¿Está definido cómo se vinculan trabajos futuros? [Completeness, Spec §FR-003]
- [x] CHK004 - ¿Está definida la vinculación automática de los 44 existentes y qué pasa con los que no coinciden? [Completeness, Spec §FR-002, research D2]

## Requirement Clarity

- [x] CHK005 - ¿Está claro el criterio para precargar el técnico cuando hay varios trabajos? [Clarity, Spec §FR-006]
- [x] CHK006 - ¿Está claro que la sugerencia sólo agrega y nunca quita? [Clarity, Spec §FR-004, Clarifications]
- [x] CHK007 - ¿Está definido el aviso visible de que se tildaron solos? [Clarity, Spec §FR-004]

## Requirement Consistency

- [x] CHK008 - ¿Es consistente "sin trabajos en Envío" con la regla de la spec 120? [Consistency, Spec §FR-008]
- [x] CHK009 - ¿Es consistente "sólo técnicos activos" con la regla de altas de la spec 107? [Consistency, Spec US2 escenario 4]
- [x] CHK010 - ¿Es consistente la unicidad producto↔trabajo con el caso de dos renglones del mismo producto? [Consistency, Edge Cases]

## Scenario & Edge Case Coverage

- [x] CHK011 - ¿Se cubre la falla del pedido de sugerencias? [Exception, Spec §FR-009]
- [x] CHK012 - ¿Se cubren productos dados de baja o borrados? [Edge Case]
- [x] CHK013 - ¿Se cubre que un trabajo quitado no reaparezca al sumar otra venta que no lo tiene? [Edge Case]
- [x] CHK014 - ¿Se cubre el borrador ya confirmado en Nueva Venta? [Coverage, Spec §FR-005]

## Datos y migración

- [x] CHK015 - ¿Hay criterio medible de la vinculación automática? [Measurability, Spec §SC-002]
- [x] CHK016 - ¿Está definida la reversión? [Recovery, data-model.md]
- [x] CHK017 - ¿Se mantiene la garantía sin efectos colaterales? [Consistency, Spec §FR-010]

## Notes

- Todos los ítems pasan con la spec y el research actuales.
