# Integración, seguridad y envío — Checklist de calidad de requisitos: WhatsApp (spec 117)

**Purpose**: validar que los requisitos de la integración con Meta estén completos, inequívocos y
medibles antes de implementar. Cada mensaje enviado **cuesta** y **no se puede retirar**; las
credenciales dan control total del número del negocio.

**Created**: 2026-12-06
**Feature**: [spec.md](../spec.md) | [plan.md](../plan.md) | [contracts/](../contracts/)

**Cómo leer esto**: cada ítem evalúa si el **requisito está bien escrito**, no si el código funciona.

---

## Credenciales y seguridad

- [x] CHK001 ¿Está especificado qué credenciales se cifran y que nunca vuelven a la interfaz? [Spec §FR-002, SC-005]
- [x] CHK002 ¿Está definido qué pasa al guardar el formulario con los secretos vacíos? [Spec §FR-002]
- [x] CHK003 ¿Está especificado que el PIN de registro no se persiste? [Spec §FR-006]
- [x] CHK004 ¿Se define la validación de autenticidad de los eventos de Meta y el comportamiento sin App Secret? [Spec §FR-020, contracts/webhook-meta.md]
- [x] CHK005 ¿Se especifica que los registros de diagnóstico no contienen credenciales ni el PDF? [Spec §FR-007, data-model §wa_operaciones_log]
- [x] CHK006 ¿Está definido quién configura (Admin) y quién envía (permiso de ver el documento)? [Spec §Clarifications, FR-001, FR-013]

## Envío (costo e irreversibilidad)

- [x] CHK007 ¿Está especificado cómo se evita el doble envío por doble clic? [Spec §Edge Cases; plan §Flujo de envío (lock)]
- [x] CHK008 ¿Se define qué pasa si Meta no responde y por qué no hay reintento automático? [Spec §Clarifications, Edge Cases]
- [x] CHK009 ¿Está definido que el usuario ve el número final y el mensaje antes de enviar? [Spec §FR-014, FR-015]
- [x] CHK010 ¿Se especifica la regla de validación del teléfono y la normalización argentina con su caso ambiguo? [Spec §Edge Cases; research R9]
- [x] CHK011 ¿Está definido que ninguna variable sale vacía y con qué reemplazo? [Spec §Edge Cases, SC-003; data-model §DatoPlantilla]
- [x] CHK012 ¿Se define qué significa "documento_numero" para Venta y Presupuesto? [data-model §DatoPlantilla — **corregido en este checklist**: es el número que imprime el PDF (`nro_comprobante` / `nro_presupuesto`)]
- [x] CHK013 ¿Está definido el nombre del archivo PDF que ve el cliente? [Spec §FR-017 — **agregado en este checklist**]
- [x] CHK014 ¿Se especifica que el PDF enviado es idéntico al de "Ver Detalle"? [Spec §FR-017; research R11]
- [x] CHK015 ¿Está definido qué ve el usuario cuando la integración o el uso no están listos? [Spec §FR-019, US2 escenario 7]

## Estados y eventos

- [x] CHK016 ¿Están definidos todos los estados del envío y sus transiciones válidas? [data-model §Máquina de estados; Spec §FR-021]
- [x] CHK017 ¿Se especifica el comportamiento ante eventos duplicados y desordenados? [Spec US4 escenarios 3–4]
- [x] CHK018 ¿Se define qué hacer con eventos de mensajes desconocidos o campos no soportados? [Spec §FR-024, Edge Cases]
- [x] CHK019 ¿Está especificado que los eventos se aceptan aunque la función esté desactivada? [Spec §Edge Cases]
- [x] CHK020 ¿Se define cómo se asocia un mensaje entrante a un cliente, incluido el caso ambiguo? [Spec §FR-022; research R10]

## Alcance (decisiones del usuario)

- [x] CHK021 ¿Queda explícito que los entrantes se guardan **sin** bandeja ni pantalla de lectura? [Spec §Clarifications, FR-022 — **corregido en este checklist**: el historial de la pestaña tenía un filtro "incluir entrantes" que funcionaba como bandeja encubierta; se quitó del contrato]
- [x] CHK022 ¿Queda explícito que el envío es uno por vez, sin masivo? [Spec §Clarifications]
- [x] CHK023 ¿Queda explícito que no hay coexistencia con la app del celular? [Spec §Contexto, Assumptions]
- [x] CHK024 ¿Está definido qué partes reutiliza Seguimientos y que no requieren cambiar la estructura de datos? [Spec SC-007; research R7; plan §Structure Decision]

## Operación y diagnóstico

- [x] CHK025 ¿Está definido qué datos de salud del número se muestran y cuándo la integración pasa a "Caída"? [Spec §FR-005, FR-027; research R12]
- [x] CHK026 ¿Se especifica la notificación de caída y cuándo desaparece? [Spec §FR-027]
- [x] CHK027 ¿Está definida la retención de mensajes y de operaciones? [Spec §Clarifications; FR-007]
- [x] CHK028 ¿Se especifica qué hacer si la creación automática de plantillas falla? [research R8 — fallback manual con guía]
- [x] CHK029 ¿Se define el reflejo de una recategorización de Meta (utility → marketing) y su advertencia? [Spec §FR-012, US3 escenario 3]

## Criterios de aceptación

- [x] CHK030 ¿Cada historia tiene una prueba independiente ejecutable sin tocar el número real del negocio? [Spec §User Stories; quickstart.md]
- [x] CHK031 ¿Los Success Criteria son medibles sin conocer la implementación? [Spec §SC-001..SC-007]

## Notas

- 3 correcciones aplicadas a la spec/contratos durante este checklist (CHK012, CHK013, CHK021).
