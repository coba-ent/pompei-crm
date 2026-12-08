# Envíos automáticos Checklist: Seguimientos por WhatsApp

**Purpose**: Validar la calidad de los requisitos de un módulo que manda mensajes pagos e irreversibles
a clientes **sin intervención humana** (motor programado, regla, recambio, Meta Marketing).
**Created**: 2026-12-08
**Feature**: [spec.md](../spec.md)

**Note**: Profundidad estándar; audiencia: revisor antes de implementar. Foco: (1) que nada salga de más
o dos veces, (2) que las condiciones de cancelación y alcance estén completas. Ítems que fallaron en la
primera pasada se corrigieron en la spec en el mismo paso (ver Notas).

## Requirement Completeness

- [x] CHK001 - ¿Está especificado qué datos registra cada seguimiento (tipo, origen, estado, motivo, intento anterior, mensaje)? [Completeness, Spec §FR-001]
- [x] CHK002 - ¿Están definidas todas las condiciones que cancelan un seguimiento de presupuesto (venta, rechazo, aceptación, eliminación)? [Completeness, Spec §FR-014]
- [x] CHK003 - ¿Está definido qué pasa con los recordatorios cuando se desmarca un producto, se quita un cliente o se elimina la venta de origen? [Completeness, Spec §FR-024, §FR-026, Edge Cases]
- [x] CHK004 - ¿Está definido qué fecha de la venta se usa para calcular el recambio? [Completeness, Spec §FR-021] — corregido: fecha de emisión.
- [x] CHK005 - ¿Está definido el efecto de cambiar el intervalo de un producto con recambio sobre lo ya programado? [Gap → Spec §FR-021b]
- [x] CHK006 - ¿Está definido dónde y cómo se desmarca "No enviar seguimientos"? [Gap → Spec §FR-031b]
- [x] CHK007 - ¿Están definidos los permisos para programar, gestionar, configurar y ver? [Completeness, Spec §FR-051]

## Requirement Clarity

- [x] CHK008 - ¿Está cuantificada la ventana horaria (horas, días, zona horaria) y su valor por defecto? [Clarity, Spec §FR-040]
- [x] CHK009 - ¿Está definido a qué hora sale un seguimiento que nace de una fecha (regla, recambio)? [Clarity, Spec §FR-016b]
- [x] CHK010 - ¿Está definido qué cuenta para el tope diario (automáticos vs. "Enviar ahora", día en hora de Argentina)? [Clarity, Spec §FR-002, §FR-031]
- [x] CHK011 - ¿Está definido con precisión cuándo un seguimiento cuenta como *Respondido*? [Clarity, Spec §FR-032]
- [x] CHK012 - ¿Está definido "pendiente" para la regla y si un presupuesto vencido califica? [Clarity, Assumptions, Edge Cases]

## Requirement Consistency

- [x] CHK013 - ¿Es consistente "uno programado por presupuesto" entre el botón (FR-011) y la regla (FR-016)? [Consistency]
- [x] CHK014 - ¿Son consistentes los cambios a la spec 117 (masivo automático, categoría Marketing) con la doc de dominio §5.4? [Consistency, Contexto]
- [x] CHK015 - ¿Es consistente el tratamiento de "sin plantilla aprobada" (queda programado) con "integración caída" (queda programado) y "sin teléfono" (omitido)? [Consistency, Spec US5, Edge Cases]

## Acceptance Criteria Quality

- [x] CHK016 - ¿Son medibles la puntualidad del envío y la no-duplicación? [Measurability, Spec §SC-002, §SC-004]
- [x] CHK017 - ¿Es verificable objetivamente que activar la regla o el recambio no barre el histórico? [Measurability, Spec §SC-005, §FR-016, §FR-023]

## Scenario Coverage

- [x] CHK018 - ¿Están cubiertos los flujos de excepción de Meta (sin WhatsApp, sin respuesta, baja de marketing, tope de marketing)? [Coverage, Edge Cases, Spec §FR-007, §FR-008] — se agregó el tope de marketing (131049).
- [x] CHK019 - ¿Están cubiertos los envíos concurrentes (comando superpuesto + acción manual)? [Coverage, Spec §FR-004]
- [x] CHK020 - ¿Está cubierta la recuperación cuando la integración vuelve después de una caída (respetando el tope)? [Coverage, Recovery, Edge Cases]
- [x] CHK021 - ¿Está definido qué ve el usuario de un seguimiento fuera de la ventana ("sale el …")? [Coverage, Spec US5]

## Edge Case Coverage

- [x] CHK022 - ¿Está definido el recambio para ventas a clientes comodín? [Edge Case] — corregido: no generan recordatorio.
- [x] CHK023 - ¿Está definido qué PDF se manda si el presupuesto se editó después de programar? [Edge Case]
- [x] CHK024 - ¿Está definido el comportamiento con varios seguimientos al mismo cliente el mismo día? [Edge Case]

## Dependencies & Assumptions

- [x] CHK025 - ¿Está documentada la dependencia de la línea propia de Pompei para clientes reales? [Assumption]
- [x] CHK026 - ¿Está documentado el costo/categoría Marketing y sus consecuencias? [Assumption, Contexto]
- [x] CHK027 - ¿Está documentado que el módulo no usa `logs_auditoria` por decisión del usuario? [Assumption]

## Notes

- Fallaron en la primera pasada y se corrigieron en `spec.md`: CHK004 (fecha de emisión), CHK005
  (FR-021b), CHK006 (FR-031b), CHK010 (tope y "Enviar ahora"), CHK018 (131049), CHK022 (comodín).
