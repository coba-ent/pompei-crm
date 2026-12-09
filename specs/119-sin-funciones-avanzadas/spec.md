# Feature Specification: Quitar "Funciones Avanzadas" (todo el CRM siempre habilitado)

**Feature Branch**: `119-sin-funciones-avanzadas`

**Created**: 2026-12-09

**Status**: Lista para implementar (cadena specify→analyze completa, 09/12/2026)

**Input**: User description: "Eliminar el panel Configuración → Funciones Avanzadas y sus switches de habilitar/deshabilitar, heredados de Contagram. Es un sistema a medida: el negocio quiere todas las funciones habilitadas siempre, que no se puedan desactivar y que no haya pantalla para hacerlo. Los módulos propios (Facturación electrónica, Abonos, Retenciones, Depósitos) quedan siempre activos; las integraciones (Mercado Libre, Tiendanube, WhatsApp, Bot de Mercado Libre) dependen de su propia configuración/conexión en vez de un switch genérico. Borrar del todo las tres funciones que nunca se construyeron: IA, Reportes por email y Lector de código de barras."

## Contexto

El panel **Funciones Avanzadas** (spec 011, `docs/documentacion_principal_crm.md` §5.1) calca una
pantalla de Contagram: una tarjeta por función con un switch Sí/No. En Contagram tiene sentido porque
es un SaaS que habilita módulos según el plan que paga cada empresa. En este CRM —**single-tenant, hecho
a medida para un único negocio**— no aporta nada y agrega riesgo:

- Cualquier usuario con acceso a Configuración puede apagar por error la facturación electrónica o la
  sincronización con Mercado Libre, y el sistema deja de facturar o de sincronizar "en silencio".
- Cuatro de los switches (Abonos, Retenciones, Depósitos y, hasta hoy, las tres no construidas) **no
  controlan nada**: ninguna línea de código los consulta. Son decorativos, el mismo problema que ya
  motivó quitar "Ventas sin stock" el 02/08/2026 (§5.1, excepción al principio rector).
- Tres funciones (**IA, Reportes por email, Lector de código de barras**) figuran como "Próximamente"
  pero no existen en el CRM y no están planificadas.

Estado real relevado el 09/12/2026 (lectura, sin cambios):

| Función | Producción | ¿La consulta el código? | Qué controla hoy |
|---|---|---|---|
| Facturación electrónica | Sí | Sí (4 lugares) | Botón "Enviar a ARCA" de Ventas/NC-ND, emisión automática de NC/ND, registro del CAE del proveedor en Compras |
| Mercado Libre | Sí | Sí (cliente API + 6 sincronizadores/conversores + sidebar + pestaña) | Bloquea toda llamada a la API de ML |
| Tiendanube | Sí | Sí (cliente API + 4 servicios + sidebar + pestaña) | Bloquea escrituras y sincronizaciones de TN |
| Reportes por email | No (no disponible) | No | Nada |
| Abonos | Sí | No | Nada |
| IA | No (no disponible) | No | Nada |
| Retenciones | Sí | No | Nada |
| Depósitos | Sí | Sólo la pestaña de Configuración | Visibilidad de la pestaña |
| Lector de código de barras | No (no disponible) | No | Nada |
| Bot de Mercado Libre | No | Sólo en código comentado (webhook de ML desconectado) | Nada en la práctica |
| WhatsApp | Sí | Sí (botones, Seguimientos, rutas, comando) | Visibilidad del envío y del módulo Seguimientos |

En producción **todas las funciones construidas están activas**, las cuentas de ML y Tiendanube están
conectadas, WhatsApp está conectado y hay certificado fiscal activo: quitar los switches **no cambia el
comportamiento de producción**, salvo que desaparece la posibilidad de apagar algo por error.

> **Divergencia deliberada respecto de Contagram** (se documenta, no se hace en silencio): esta spec
> elimina una pantalla relevada de Contagram (`docs/informe_contagram_funciones_avanzadas.md` §1). El
> principio rector de fidelidad estructural (CLAUDE.md) cede ante una decisión explícita del usuario
> (09/12/2026): *"es un sistema a medida, ellos quieren todas las funciones habilitadas siempre; es
> una imbecilidad que se puedan desactivar y que tenga un front"*.

## Clarifications

### Session 2026-12-09 (decisiones del usuario, antes de la cadena)

- Q: ¿Se elimina el panel Funciones Avanzadas? → A: **Sí**, pantalla y switches; todo queda habilitado
  siempre y no hay forma de desactivarlo desde la aplicación.
- Q: ¿Qué se hace con IA, Reportes por email y Lector de código de barras (nunca construidas)? → A:
  **Se borran** del todo: no quedan como switch, ni como "Próximamente", ni como pendiente.
- Q: ¿Las integraciones se siguen pudiendo cortar? → A: Sí, pero **desde su propia configuración**
  (conectar/desconectar, modo sólo lectura), no desde un switch genérico.

### Session 2026-12-09 (clarify — resueltas con defaults razonables, sin interrumpir al usuario)

- Q: Sin switch de Facturación electrónica, ¿cuándo se ofrece "Enviar a ARCA" y la emisión automática
  de NC/ND? → A: Cuando hay un **certificado fiscal activo** cargado (lo mismo que hace falta para
  emitir de verdad). Sin certificado, la acción no aparece y la NC/ND se guarda sin comprobante fiscal,
  como hoy con el switch apagado.
- Q: El CAE que declara el proveedor en una Compra, ¿se sigue registrando sólo con facturación activa?
  → A: **Se registra siempre** que se cargue: es un dato del comprobante del proveedor, no una llamada
  a ARCA.
- Q: Sin switch de WhatsApp, ¿cuándo aparecen el botón "Enviar por WhatsApp", el módulo Seguimientos y
  su envío automático? → A: Cuando la integración WhatsApp está **configurada** (credenciales cargadas
  en Configuración → WhatsApp). No se condiciona a que esté "conectada" en ese instante, para que una
  caída transitoria de Meta no esconda los botones: el envío informa el error, como ya hace.
- Q: El encendido del Bot de Mercado Libre, ¿dónde queda? → A: En **su propia pantalla de
  configuración** (Configuración → Mercado Libre → Bot), como un interruptor "Bot activo", apagado
  por defecto. Se conserva el valor actual (apagado). La bandeja sigue oculta en el menú mientras el
  webhook de ML esté desconectado (spec 118).
- Q: ¿Los links "Mercado Libre" y "Tiendanube" del menú Ingresos y las pestañas de Configuración
  quedan siempre visibles? → A: **Sí**, siempre visibles (con su permiso). Si la cuenta no está
  conectada, la propia pantalla lo dice e invita a conectarla.
- Q: ¿Qué pestaña abre por defecto Configuración & Ajustes al desaparecer "Funciones Avanzadas"? →
  A: La **primera pestaña restante** (Depósitos). `?tab=<clave>` sigue abriendo la pedida.
- Q: El permiso "Administrar Funciones Avanzadas" (`configuracion.funciones`), ¿qué pasa? → A: **Se
  elimina** (también de los roles que lo tengan). La pantalla del bot, que lo usaba para guardar, pasa
  a exigir lo mismo que el resto de Configuración & Ajustes (Admin).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Configuración sin panel de funciones (Priority: P1)

Un administrador entra a Configuración & Ajustes y ya no ve la pestaña "Funciones Avanzadas" ni
ningún switch para encender o apagar módulos. Ve directamente las pestañas de configuración de cada
área (Depósitos, Mercado Libre, Tiendanube, Facturación Electrónica, WhatsApp, Ventas, Vendedores),
todas visibles.

**Why this priority**: es el pedido explícito del usuario y elimina el riesgo de apagar algo por error.

**Independent Test**: entrar a Configuración & Ajustes como Admin y comprobar que no hay pestaña ni
pantalla de Funciones Avanzadas, que la dirección vieja de la pantalla ya no existe y que las demás
pestañas están todas visibles.

**Acceptance Scenarios**:

1. **Given** un Admin, **When** abre Configuración & Ajustes, **Then** no aparece "Funciones Avanzadas"
   y se abre la primera pestaña (Depósitos).
2. **Given** un Admin, **When** entra a la dirección de la vieja pantalla de Funciones Avanzadas,
   **Then** obtiene "página no encontrada".
3. **Given** un Admin, **When** abre Configuración & Ajustes con `?tab=whatsapp`, **Then** se abre la
   pestaña WhatsApp.
4. **Given** un Admin, **When** revisa el listado de permisos en Roles, **Then** ya no figura
   "Administrar Funciones Avanzadas" y el texto del módulo Configuración no la menciona.

---

### User Story 2 - Módulos propios siempre activos (Priority: P1)

Facturación electrónica, Abonos, Retenciones y Depósitos funcionan siempre, sin depender de ningún
switch. La facturación electrónica se ofrece cuando el negocio tiene cargado un certificado fiscal
activo, que es lo único que realmente necesita para emitir.

**Why this priority**: la facturación es crítica (principio III de la constitución); no puede quedar
apagada por un switch olvidado.

**Independent Test**: con certificado fiscal activo, una venta A/B/C sin CAE ofrece "Enviar a ARCA";
sin certificado, no lo ofrece. Una Compra con CAE del proveedor lo registra siempre.

**Acceptance Scenarios**:

1. **Given** un certificado fiscal activo y una venta tipo B sin CAE, **When** se abre la venta,
   **Then** está disponible "Enviar a ARCA".
2. **Given** que no hay certificado fiscal activo, **When** se abre la misma venta, **Then** "Enviar a
   ARCA" no está disponible.
3. **Given** una venta con CAE aprobado y certificado activo, **When** se crea una nota de crédito
   sobre ella, **Then** se intenta emitir su comprobante fiscal como hoy con la función activa.
4. **Given** una Compra en la que se cargan CAE, punto de venta y número del proveedor, **When** se
   guarda, **Then** el comprobante fiscal del proveedor queda registrado.
5. **Given** cualquier usuario con permiso, **When** usa Abonos, Retenciones o Depósitos, **Then**
   funcionan sin ninguna condición adicional (ya era así; sólo desaparece el switch decorativo).

---

### User Story 3 - Integraciones gobernadas por su propia conexión (Priority: P2)

Mercado Libre y Tiendanube operan cuando su cuenta está conectada y se cortan desde su propia pantalla
(desconectar, o "modo sólo lectura" para frenar escrituras). WhatsApp se ofrece cuando está
configurada. Los links del menú y las pestañas de configuración de estas integraciones están siempre
visibles.

**Why this priority**: mantiene la posibilidad de cortar una integración ante un problema, pero en el
lugar donde corresponde.

**Independent Test**: con la cuenta de ML conectada, la sincronización corre sin ningún switch; con la
cuenta desconectada, se bloquea con el mensaje "No hay ninguna cuenta de Mercado Libre conectada";
con modo sólo lectura, se bloquean las escrituras. Con WhatsApp sin configurar, no aparece el botón ni
el módulo Seguimientos.

**Acceptance Scenarios**:

1. **Given** una cuenta de ML conectada, **When** corre una sincronización de órdenes, stock o
   precios, **Then** se ejecuta (ya no existe el bloqueo "función desactivada en Funciones Avanzadas").
2. **Given** ninguna cuenta de ML conectada, **When** corre una sincronización, **Then** se bloquea con
   el aviso de cuenta no conectada (comportamiento existente).
3. **Given** "modo sólo lectura" activo en ML o Tiendanube, **When** se intenta una escritura, **Then**
   se bloquea (comportamiento existente).
4. **Given** una conexión de Tiendanube completa y no caída, **When** se escribe stock o precio, **Then**
   se ejecuta sin consultar ningún switch.
5. **Given** WhatsApp configurado, **When** un vendedor abre una venta o presupuesto, **Then** ve
   "Enviar por WhatsApp", y con permiso ve Mensajería → Seguimientos.
6. **Given** WhatsApp sin configurar, **When** se abre una venta, **Then** no aparece el botón, el menú
   Seguimientos no aparece, las rutas de Seguimientos responden "página no encontrada" y el comando de
   envío automático no hace nada.
7. **Given** cualquier estado de conexión, **When** se abre el menú Ingresos o Configuración, **Then**
   los links "Mercado Libre" y "Tiendanube" y sus pestañas están visibles (con el permiso
   correspondiente).

---

### User Story 4 - El Bot de Mercado Libre se enciende desde su pantalla (Priority: P3)

El encendido del bot de sugerencias pasa a la pantalla Configuración → Mercado Libre → Bot, junto con
su tono e instrucciones. Queda apagado, como está hoy.

**Why this priority**: el bot está apagado y su webhook desconectado; sólo hay que darle un lugar a su
interruptor para no perderlo.

**Independent Test**: abrir la pantalla del bot, ver el interruptor "Bot activo" apagado, prenderlo y
guardar; recargar y verlo prendido.

**Acceptance Scenarios**:

1. **Given** la migración aplicada sobre una base con el bot apagado, **When** se abre la pantalla del
   bot, **Then** "Bot activo" está apagado.
2. **Given** un Admin, **When** activa "Bot activo" y guarda, **Then** queda persistido y la pantalla
   ya no remite a Funciones Avanzadas.
3. **Given** el bot activo y el webhook reconectado en el futuro, **When** llega un mensaje de
   comprador, **Then** se encola la sugerencia (la condición pasa a leer este interruptor).

### Edge Cases

- **Base con alguna función construida apagada** (no es el caso de producción, pero puede pasar en una
  copia local): al quitar los switches, esa función queda habilitada. Se acepta: es exactamente lo que
  pidió el usuario. La migración informa por consola qué funciones estaban apagadas antes de borrar la
  tabla.
- **Links o favoritos a la vieja pantalla** `configuracion/funciones`: responden "página no encontrada".
- **Certificado fiscal vencido pero marcado activo**: se sigue ofreciendo "Enviar a ARCA" y el error de
  ARCA se informa como hoy (la alerta de vencimiento ya existe, principio III).
- **WhatsApp con credenciales cargadas pero conexión caída**: el botón sigue visible y el envío informa
  el error; los seguimientos programados fallan con el motivo correspondiente (comportamiento de la
  spec 118).
- **Rol que tenía el permiso "Administrar Funciones Avanzadas"**: lo pierde sin efecto práctico (la
  pantalla deja de existir).
- **Volver atrás la migración**: se recrea la tabla con todas las funciones construidas activas y el
  bot con el valor guardado en su configuración (mejor esfuerzo, para poder revertir un deploy).

## Requirements *(mandatory)*

### Functional Requirements

**Panel y datos**

- **FR-001**: El sistema MUST dejar de tener la pantalla y la pestaña "Funciones Avanzadas", y su
  dirección MUST responder "página no encontrada".
- **FR-002**: El sistema MUST dejar de guardar un estado habilitado/deshabilitado por función: la tabla
  de funciones avanzadas se elimina, junto con su carga inicial.
- **FR-003**: Las funciones IA, Reportes por email y Lector de código de barras MUST desaparecer del
  sistema y de la documentación de alcance (no quedan como "Próximamente" ni como pendientes).
- **FR-004**: El permiso "Administrar Funciones Avanzadas" MUST eliminarse, también de los roles que lo
  tengan asignado, y la descripción del módulo Configuración en Roles MUST dejar de mencionarlo.
- **FR-005**: Configuración & Ajustes MUST mostrar siempre todas sus pestañas (Depósitos, Mercado Libre,
  Tiendanube, Facturación Electrónica, WhatsApp, Ventas, Vendedores) y abrir la primera por defecto;
  `?tab=<clave>` MUST seguir abriendo la pestaña pedida.

**Módulos propios**

- **FR-006**: Abonos, Retenciones y Depósitos MUST funcionar sin ninguna condición de habilitación.
- **FR-007**: "Enviar a ARCA" (ventas y notas) y la emisión automática del comprobante fiscal de una
  NC/ND MUST estar disponibles cuando exista un certificado fiscal activo, en lugar de depender de un
  switch.
- **FR-008**: El comprobante fiscal declarado por el proveedor en una Compra MUST registrarse siempre
  que se cargue su CAE.

**Integraciones**

- **FR-009**: Las operaciones contra Mercado Libre MUST depender sólo de que haya una cuenta conectada
  y, para escrituras, de que no esté activo el modo sólo lectura. El mensaje "función desactivada en
  Funciones Avanzadas" MUST desaparecer.
- **FR-010**: Las operaciones contra Tiendanube MUST depender sólo de su conexión (completa y no
  caída) y, para escrituras, del modo sólo lectura.
- **FR-011**: La conversión de órdenes de ML y Tiendanube a ventas MUST dejar de consultar un switch.
- **FR-012**: El botón "Enviar por WhatsApp", el módulo Seguimientos (menú, rutas, modal de programar,
  tarjeta en el presupuesto) y el envío automático de seguimientos MUST estar disponibles cuando la
  integración WhatsApp esté configurada (credenciales cargadas), y ocultos / "página no encontrada" /
  sin efecto cuando no.
- **FR-013**: Los links "Mercado Libre" y "Tiendanube" del menú Ingresos MUST mostrarse siempre a quien
  tenga el permiso de ver ventas; si la integración no está conectada, esas pantallas MUST mostrar un
  aviso con un link a su configuración.
- **FR-014**: El encendido del Bot de Mercado Libre MUST vivir en la configuración del bot, editable
  desde su pantalla, apagado por defecto y conservando el valor que tenía.
- **FR-015**: La pantalla del bot MUST poder guardarse por un Admin sin el permiso eliminado.

**Transición**

- **FR-016**: La migración MUST copiar el estado del bot a su configuración antes de eliminar la tabla,
  y MUST informar por consola las funciones construidas que estuvieran apagadas.
- **FR-017**: La migración MUST ser reversible (mejor esfuerzo: tabla recreada con las funciones
  construidas activas).
- **FR-018**: La documentación de dominio MUST reflejar el cambio: §5.1 reescrita como decisión
  documentada, referencias a "activable desde Funciones Avanzadas" corregidas y el modelo de datos sin
  la tabla.

### Key Entities

- **Configuración del Bot de Mercado Libre** (existente): suma el atributo "bot activo" (sí/no).
- **Función avanzada** (existente): se elimina.
- **Permiso "Administrar Funciones Avanzadas"** (existente): se elimina.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: No queda ninguna pantalla, pestaña, switch ni texto visible que permita habilitar o
  deshabilitar un módulo del CRM.
- **SC-002**: En producción, después del deploy, facturación, sincronizaciones de ML/Tiendanube,
  WhatsApp y Seguimientos se comportan igual que antes (mismo resultado en los mismos casos).
- **SC-003**: Ningún código, vista ni test consulta ya el estado de una función avanzada.
- **SC-004**: La suite de tests de las áreas tocadas (Configuración, Facturación, ML, Tiendanube,
  WhatsApp, Seguimientos, Bot) queda en verde sin fallas nuevas respecto de `main`.

## Assumptions

- El estado de producción relevado el 09/12/2026 (todo lo construido activo, integraciones conectadas,
  certificado activo, bot apagado) sigue igual al momento del deploy.
- "Configurada" para WhatsApp es lo que ya define la integración (spec 117): credenciales mínimas
  cargadas.
- No hace falta un interruptor nuevo para Mercado Libre ni Tiendanube: desconectar la cuenta y el modo
  sólo lectura ya cubren la necesidad de cortarlas.
- El módulo Mensajería de ML sigue oculto (spec 118) y su webhook desconectado; esta spec no lo
  reactiva.
