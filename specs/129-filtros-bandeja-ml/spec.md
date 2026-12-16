# Feature Specification: Filtros de la bandeja de Mercado Libre

**Feature Branch**: `129-filtros-bandeja-ml` | **Created**: 2026-12-16 | **Status**: En producción desde el 16/12/2026

**Input**: "¿Podríamos agregar más filtros para las conversaciones de ML?" El usuario aprobó estado, tipo, gestión por
tipo y un buscador más amplio. Sugerencia del bot y fecha quedan para después.

## Clarifications

### Session 2026-12-16

- Q: ¿Qué se ve al entrar? → A: Todas, como hoy. Los filtros no se recuerdan al volver a entrar: un filtro olvidado
  escondería mensajes nuevos.
- Q: ¿Qué cuenta el número de Pendientes? → A: Las pendientes que se verían con el tipo y la gestión elegidos. No
  depende de la búsqueda.
- Q: ¿En qué orden van las Pendientes? → A: La más reciente primero, como en las otras. (Cambiado el 16/12/2026 a
  pedido de Pompei: al principio iba primero la que esperaba hace más.)
- Q: ¿En qué texto se busca? → A: En todos los mensajes de la conversación, no sólo en el último.

## User Scenarios & Testing

### User Story 1 - Ver sólo lo que falta contestar (P1)

El vendedor toca "Pendientes" y contesta de corrido, empezando por la más reciente.

**Independent Test**: con pendientes y respondidas mezcladas, elegir cada opción y revisar lista, orden y número.

1. **Given** conversaciones en los dos estados, **When** elige Pendientes, **Then** ve sólo las pendientes, primero la
   más reciente.
2. **Given** Pendientes elegido, **When** contesta la conversación abierta, **Then** sale de la lista, el número baja y
   el chat sigue abierto.
3. **Given** Todas o Respondidas, **Then** el orden es el de siempre: la más reciente primero.

### User Story 2 - Encontrar una conversación (P1)

1. **Given** un comprador que pasa su número de venta, **When** lo busca, **Then** aparece su conversación, también si
   la compra fue un carrito.
2. **When** busca "botiquin", **Then** aparecen las conversaciones de ese producto y las que lo nombran en un mensaje.
3. **When** escribe varias palabras, **Then** aparecen las que las tienen todas, en cualquier dato.

### User Story 3 - Separar por tipo y por gestión (P2)

1. **When** elige Preguntas o Post-venta, **Then** ve sólo ésas.
2. **When** elige "Factura pedida", **Then** ve las que tienen esa gestión abierta, estén o no contestadas.
3. **Given** filtros puestos en el botón Filtros, **Then** el botón muestra cuántos hay y "Limpiar" los saca.

### Edge Cases

- Nada coincide: la lista lo dice y ofrece quitar los filtros.
- Entra un mensaje que no coincide con el filtro: no aparece en la lista, pero la campanita avisa igual.
- Se abre desde la campanita una conversación fuera del filtro: se abre y los filtros no cambian.
- Un valor de filtro desconocido se ignora.

## Requirements

- **FR-001**: La bandeja MUST ofrecer a la vista Todas, Pendientes y Respondidas, con el número de pendientes.
- **FR-002**: Pendientes MUST ordenarse por el último mensaje, del más nuevo al más viejo.
- **FR-003**: MUST poder filtrarse por tipo (pregunta, post-venta) y por gestión abierta (cualquiera o un tipo).
- **FR-004**: Estado, tipo, gestión y búsqueda MUST combinarse: se ven las que cumplen todo.
- **FR-005**: La búsqueda MUST abarcar apodo, id y nombre del comprador, número de orden y de pack, publicación, título
  y producto, y el texto de los mensajes.
- **FR-006**: Los números de orden, pack, publicación y comprador MUST buscarse sólo con 5 o más cifras seguidas, para
  que "60" no traiga cualquier número que contenga 60.
- **FR-007**: El botón Filtros MUST mostrar cuántos filtros de tipo y gestión hay puestos y permitir limpiarlos.
- **FR-008**: La actualización en vivo MUST respetar los filtros puestos, la página y el chat abierto.
- **FR-009**: Filtrar MUST no recargar la página ni cambiar datos o permisos.

## Success Criteria

- **SC-001**: Las pendientes se ven con un clic.
- **SC-002**: Un número de venta de Mercado Libre encuentra su conversación, si existe, en la primera búsqueda.
- **SC-003**: La lista responde en menos de 1 segundo con 2.000 conversaciones.

## Assumptions

- La búsqueda por número usa el de Mercado Libre, que es el que conoce el comprador.
- "Cerrada" existe en los datos pero no se usa: se ve en Todas y en Respondidas.
- Fuera de alcance: filtros por sugerencia del bot, fecha y vendedor; guardar filtros.
