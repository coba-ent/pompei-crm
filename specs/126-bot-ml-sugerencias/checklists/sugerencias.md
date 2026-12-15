# Checklist de requisitos: sugerencias, gestiones y medición

**Purpose**: validar que los requisitos estén completos y sin ambigüedad antes de las tareas
**Created**: 2026-12-15
**Feature**: [spec.md](../spec.md)

## Seguridad del envío

- [X] CHK001 ¿Está prohibido en forma explícita y medible el envío sin una persona? [Clarity, Spec §FR-002, §SC-001]
- [X] CHK002 ¿Se define quién puede enviar, descartar, pedir y resolver? [Completeness, Spec §FR-011, §FR-019, contracts]
- [X] CHK003 ¿Se define qué pasa si una plantilla queda sin completar? [Edge Case, Spec §FR-006, research R4]

## Claridad de la decisión

- [X] CHK004 ¿Están definidos con número "tanda", "espera" y "persona reciente"? [Clarity, Spec §FR-003, §FR-004]
- [X] CHK005 ¿Está definido cuándo una sugerencia deja de mostrarse? [Clarity, Spec §FR-007]
- [X] CHK006 ¿Se define qué reglas se saltean al pedir una sugerencia a mano? [Clarity, Spec §FR-011]
- [X] CHK007 ¿Se cubren envíos múltiples, mezcla de productos y venta sin sincronizar? [Coverage, Spec §Edge Cases]
- [X] CHK008 ¿Se cubre la ráfaga y la conversación con dos temas? [Coverage, Spec §Edge Cases]

## Gestiones

- [X] CHK009 ¿Está claro cuándo se crea, cuándo no y cuándo se agrega a una existente? [Completeness, Spec §FR-015, §FR-016]
- [X] CHK010 ¿Es consistente que contestar no cierre la gestión? [Consistency, Spec §US2, §FR-019]
- [X] CHK011 ¿Se excluye tocar datos fiscales, stock y cobros? [Completeness, Spec §FR-020]
- [X] CHK012 ¿Está documentado el caso en que un pedido queda sin gestión? [Assumption, Spec §Assumptions]

## Medición

- [X] CHK013 ¿Son medibles los resultados y el criterio de "listo"? [Measurability, Spec §FR-023]
- [X] CHK014 ¿Se aclara el sesgo de contestar desde la app de ML? [Assumption, Spec §Clarifications, §Assumptions]
- [X] CHK015 ¿Quedan fuera del paso 5 los textos provisorios? [Dependency, Spec §Assumptions]

## No funcionales

- [X] CHK016 ¿Hay tope de costo con valor? [Clarity, Spec §FR-025, §SC-006]
- [X] CHK017 ¿Se define el comportamiento si falla la IA o Mercado Libre? [Exception Flow, Spec §FR-006, §FR-029]
- [X] CHK018 ¿Hay requisitos de privacidad para logs e informe? [Coverage, Spec §FR-024, §FR-030]
- [X] CHK019 ¿Está separado el encendido en producción de la implementación? [Scope, Spec §Out of Scope]
