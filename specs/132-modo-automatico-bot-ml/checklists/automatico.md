# Checklist de requisitos: envío automático y modo único

**Purpose**: validar que los requisitos del modo automático estén completos, claros y sin contradicciones
**Created**: 2026-12-18
**Feature**: [spec.md](../spec.md)

## Completitud

- [x] CHK001 ¿Está definida la lista exacta de lo que sale solo y de lo que nunca sale solo? [Completeness, Spec §FR-002, US3]
- [x] CHK002 ¿Están listadas todas las comprobaciones previas al envío? [Completeness, Spec §FR-003]
- [x] CHK003 ¿Está definido qué pasa con las sugerencias anteriores a la activación? [Gap→resuelto, Clarifications]
- [x] CHK004 ¿Está definido qué pasa con un envío en camino al cambiar de modo? [Edge Case, Spec §Edge Cases]
- [x] CHK005 ¿Está definido el estado inicial al desplegar? [Completeness, Spec §FR-017]
- [x] CHK006 ¿Está definido qué pasa con la respuesta fuera de horario en cada modo? [Completeness, Spec §FR-005, US2-5]

## Claridad

- [x] CHK007 ¿Está cuantificado el tope diario y qué pasa al superarlo? [Clarity, Spec §FR-011]
- [x] CHK008 ¿Está cuantificado el criterio que muestra la confirmación? [Clarity, Spec §FR-007]
- [x] CHK009 ¿Es claro que la advertencia no impide activar? [Clarity, Clarifications]
- [x] CHK010 ¿Está definido el texto de la etiqueta en la bandeja? [Clarity, Spec §FR-013]

## Consistencia

- [x] CHK011 ¿La spec 131 queda consistente (sin interruptor, modo prueba en Sugerencias)? [Consistency, Spec §FR-010, FR-005]
- [x] CHK012 ¿El reemplazo del plan "caso por caso" está declarado como dependencia? [Consistency, Spec §Dependencies]
- [x] CHK013 ¿El tope general convive con el tope propio de 30 de fuera de horario sin contradicción? [Consistency, Clarifications]

## Escenarios y bordes

- [x] CHK014 ¿Están cubiertos el rechazo de Mercado Libre y la imposibilidad de consultar la pregunta? [Exception Flow, Spec §FR-012, Edge Cases]
- [x] CHK015 ¿Están cubiertas las compras de Pompei y las conversaciones resueltas? [Coverage, Spec §US3-7, FR-003]
- [x] CHK016 ¿Está cubierta la pregunta con respuesta encontrada fuera de horario? [Edge Case]
- [x] CHK017 ¿Está cubierta la falta de clave de la IA al elegir un modo? [Exception Flow, Spec §FR-009]

## No funcionales

- [x] CHK018 ¿Hay un objetivo medible de demora del envío? [Measurability, Spec §SC-003]
- [x] CHK019 ¿Está definido que los registros no llevan textos de compradores? [Privacy, Spec §FR-016]
- [x] CHK020 ¿Está definido quién puede cambiar el modo y que queda registrado? [Security, Spec §FR-008]

## Notas

- Todos los ítems pasan con la versión actual de la spec.
