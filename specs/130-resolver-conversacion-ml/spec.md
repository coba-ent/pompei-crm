# Feature Specification: Resolver una conversación sin contestarla

**Created**: 2026-12-16 | **Status**: En producción desde el 16/12/2026

**Input** (Pompei): "En estos casos precisamos que haya un botón que podamos poner como resolver o respondido o algo
para que no figuren pendientes". El ejemplo: el comprador cerró con "Gracias recibido".

## Clarifications

### Session 2026-12-16

- Q: ¿Se le manda algo al comprador? → A: No. Sólo cambia el estado en el CRM.
- Q: ¿Y si el comprador vuelve a escribir? → A: Vuelve sola a Pendiente.
- Q: ¿Se distingue de una contestada? → A: Sí, dice "Resuelta", con quién y cuándo. Aparece en Respondidas.
- Q: ¿Cierra las gestiones abiertas (factura, cambio…)? → A: ~~No: se cierra aparte.~~
  **Cambiado el mismo día**: dos botones de resolver confundían. Hay uno solo, que pregunta qué de lo anotado ya está hecho.
- Q: ¿Se puede contestar después? → A: Sí, y pasa a Respondida.

## User Stories

### US1 - Sacar de Pendientes lo que no necesita respuesta (P1)

1. **Given** una conversación pendiente, **When** toca "Resolver", **Then** queda Resuelta, sale de Pendientes, baja el
   número, se va de la campanita y no se envía nada.
2. **Given** una resuelta, **When** Mercado Libre vuelve a informar los mismos mensajes, **Then** sigue resuelta.
3. **Given** una resuelta, **When** entra un mensaje nuevo del comprador, **Then** vuelve a Pendiente.

### US2 - Deshacer (P1)

1. **Given** una resuelta, **When** toca "Volver a pendiente", **Then** vuelve a estar pendiente.

### Edge Cases

- Entró un mensaje mientras la persona miraba la pantalla: no se resuelve, se avisa y se muestra el mensaje nuevo.
- Otra persona ya la contestó o la resolvió: se avisa y se actualiza la pantalla.
- Usuario que sólo puede ver: no tiene los botones.

## Requirements

- **FR-001**: Con permiso de responder, MUST poder resolver una conversación pendiente, de post-venta o pregunta.
- **FR-002**: Resolver y reabrir MUST NOT enviar nada a Mercado Libre.
- **FR-003**: El estado Resuelta MUST valer sólo para el último mensaje que la persona tenía a la vista.
- **FR-004**: MUST guardar quién la resolvió y cuándo, y mostrarlo.
- **FR-005**: Resuelta MUST NOT contar como pendiente en la lista, el número, el título de la pestaña ni la campanita.
- **FR-006**: MUST poder volver a Pendiente y MUST seguir permitiendo contestar.
- **FR-007**: MUST haber un solo botón Resolver. Con gestiones abiertas MUST preguntar cuáles están hechas y cerrar sólo
  ésas; en una conversación ya contestada cierra sólo las gestiones.
- **FR-008**: Volver a Pendiente MUST reabrir también las gestiones cerradas en esa misma acción.

## Success Criteria

- **SC-001**: Resolver una conversación lleva un clic desde que está abierta, sin recargar.
- **SC-002**: Ningún mensaje nuevo del comprador queda escondido por una resolución anterior.

## Assumptions

- Fuera de alcance: resolver varias juntas y que el bot resuelva solo los "gracias".
