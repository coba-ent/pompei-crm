# Checklist de requisitos: factura adjunta

**Purpose**: validar que los requisitos estén completos y sin ambigüedad antes de las tareas
**Created**: 2026-12-15
**Feature**: [spec.md](../spec.md)

## Qué factura

- [X] CHK001 ¿"Factura correcta" está definida con condiciones verificables? [Clarity, Spec §FR-002]
- [X] CHK002 ¿Se define qué pasa con cada condición que falla y qué lee la persona? [Completeness, Spec §FR-003, data-model]
- [X] CHK003 ¿Se cubre la compra con varias ventas? [Coverage, Spec §US1-5, §FR-001]
- [X] CHK004 ¿Se define qué manda si el comprador cambió de pedido en la conversación? [Clarity, Spec §FR-002]
- [X] CHK005 ¿Se distingue "factura A" de "factura a nombre de"? [Ambiguity, Spec §US3-3, research R3]
- [X] CHK006 ¿Está prohibido elegir la factura desde afuera? [Security, Spec §FR-004]

## Envío

- [X] CHK007 ¿Está prohibido en forma medible el envío sin una persona? [Clarity, Spec §FR-007, §SC-004]
- [X] CHK008 ¿Se define qué pasa si falla la subida o el mensaje? [Exception Flow, Spec §FR-008, Edge Cases]
- [X] CHK009 ¿Se cubre que la factura cambie entre sugerir y enviar? [Edge Case, Spec §FR-009]
- [X] CHK010 ¿Se cubre doble clic y dos personas? [Coverage, Spec §FR-012]
- [X] CHK011 ¿Es consistente el cierre de la gestión con la spec 126? [Consistency, Spec §Clarifications, §FR-011]

## Factura posterior

- [X] CHK012 ¿Se define cuándo aparece, cuándo no y cuándo deja de verse? [Completeness, Spec §FR-014, §FR-017, §FR-018]
- [X] CHK013 ¿Está acotada la excepción a "una respuesta por mensaje"? [Clarity, Spec §FR-015]
- [X] CHK014 ¿Se cubren las gestiones abiertas antes del deploy? [Coverage, Spec §US2-5]
- [X] CHK015 ¿Se define el plazo en que tiene que aparecer? [Measurability, Spec §SC-003]

- [X] CHK019 ¿Se define qué ve la persona cuando la factura existe pero no se puede ofrecer? [Coverage, Spec §FR-024]

## Fotos y archivos

- [X] CHK020 ¿Se define cómo se ve cada tipo de archivo y cuál no se abre? [Completeness, Spec §FR-025, §FR-027]
- [X] CHK021 ¿Se define quién los puede ver y que no se guardan? [Privacy, Spec §FR-026]
- [X] CHK022 ¿Se cubren los mensajes anteriores y el archivo que ya no está? [Coverage, Spec §US4-5, §US4-6]

## Límites

- [X] CHK016 ¿Se excluye tocar comprobantes? [Completeness, Spec §FR-022]
- [X] CHK017 ¿Se define qué no puede quedar en los registros? [Privacy, Spec §FR-023]
- [X] CHK018 ¿Está documentado lo que se supone de Mercado Libre y cómo se confirma? [Assumption, Spec §Assumptions, quickstart]
