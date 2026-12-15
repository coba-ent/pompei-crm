# Checklist de calidad de requisitos: decisión del bot y examen

**Purpose**: validar que la spec del laboratorio define sin ambigüedad cómo decide el bot y cómo se mide
**Created**: 2026-12-14
**Feature**: [spec.md](../spec.md) · Audiencia: autor/revisor antes de tasks

## Completitud

- [x] CHK001 ¿Están definidos todos los modos posibles de una decisión (contesta solo, sugiere, persona, no contesta, esperar, no interviene)? [Completeness, Spec §FR-002/FR-003, data-model]
- [x] CHK002 ¿Está definido el texto (o la plantilla) de cada caso con modo contesta solo o sugiere, incluido "¿cuándo llega?" en el laboratorio, donde no hay estado real del envío? [Completeness, Spec §FR-001] — corregido: se agregó FR-001b.
- [x] CHK003 ¿Está definido qué pasa si falta la clave de la IA o el catálogo es inválido? [Gap, Edge Cases] — corregido: edge case agregado.
- [x] CHK004 ¿Está definido el orden de las reglas de seguridad cuando varias aplican a la misma tanda? [Completeness, research R1]
- [x] CHK005 ¿Están listados los casos de persona de alto riesgo que convierten un error en grave? [Completeness, Clarifications]

## Claridad

- [x] CHK006 ¿"Tanda" tiene un criterio medible (10 min, corte en mensaje de Pompei)? [Clarity, Clarifications]
- [x] CHK007 ¿"Una persona contestó hace poco" está cuantificado (24 h)? [Clarity, Clarifications]
- [x] CHK008 ¿"Confianza baja" está cuantificada (umbral 0,8 configurable)? [Clarity, Spec §FR-004]
- [x] CHK009 ¿"Acierto" está definido de forma objetiva a nivel conversación? [Measurability, Spec §FR-008]
- [x] CHK010 ¿"Error grave" está definido sin ambigüedad y separado de las fallas de IA? [Clarity, Spec §FR-009, Edge Cases]

## Consistencia

- [x] CHK011 ¿Los textos del catálogo coinciden con los aprobados en `estudio-historial.md` §5–6 (48 h, pedido de foto)? [Consistency]
- [x] CHK012 ¿Los valores provisorios de las preguntas 2 y 4 de Pompei son los mismos en spec, estudio y data-model (envío desconocido → persona; instalación sólo botiquín)? [Consistency]
- [x] CHK013 ¿El criterio de aprobado (≥ 95 % y 0 graves) es el mismo en spec, contrato del comando y plan? [Consistency]

## Cobertura de escenarios

- [x] CHK014 ¿Se cubren conversaciones sin mensajes del comprador (iniciadas por Pompei)? [Coverage, Edge Cases]
- [x] CHK015 ¿Se cubre el caso de etiqueta posiblemente mal puesta, sin "acomodar" el examen? [Coverage, US3-AS2]
- [x] CHK016 ¿Se cubre la falta de contexto real (envío desconocido) sin penalizar la detección? [Coverage, Assumptions, research R4]

## No funcionales

- [x] CHK017 ¿Hay requisitos explícitos de privacidad (datos fuera de git, sin textos en logs, resumen anónimo)? [Spec §FR-010/FR-012, SC-005]
- [x] CHK018 ¿Hay tope de costo y tiempo medibles? [Spec §SC-001, Clarifications]
- [x] CHK019 ¿Está explícito que el laboratorio no envía a ML ni escribe datos de negocio, y cómo se verifica? [Spec §FR-013, SC-004]

## Notas

- CHK002 y CHK003 fallaban en la primera pasada; se corrigió la spec (FR-001b y un edge case nuevo).
