# Research: Quitar "Funciones Avanzadas"

Relevamiento hecho el 09/12/2026 sobre el código de `main` (`3f858d5a`) y una lectura de producción
(sin escrituras).

## R1 — Qué consulta realmente cada función

`grep` de `FuncionAvanzada`, `funcion:` y de cada clave en `app/`, `resources/`, `routes/`, `config/`:

- `facturacion_electronica`: `Venta::puedeEnviarseAArca()`, `NotaCreditoDebito::puedeEnviarseAArca()`,
  `NotaCreditoDebitoController::emitirComprobanteFiscalNota()`,
  `CompraController::registrarComprobanteFiscalProveedor()`; pestaña de Configuración.
- `mercadolibre`: `ClienteMercadoLibre::peticion()` (guard general, con escape `omitir_guard_funcion`),
  `SincronizadorOrdenes`, `SincronizadorStock`, `SincronizadorStockFull`, `SincronizadorPrecios`,
  `SincronizadorTiposPublicacion`, `ConversorOrdenAVenta`; sidebar (Ingresos → Mercado Libre);
  pestaña; tarjeta con "Ver mis Órdenes".
- `tiendanube`: `ClienteTiendanubeRest::escribir()`, `SincronizadorOrdenes`, `SincronizadorStock`,
  `SincronizadorPrecios`, `ConversorOrdenAVenta`; sidebar; pestaña.
- `whatsapp`: `layouts/default` (modal de envío y JS), sidebar (Mensajería → Seguimientos),
  `presupuestos/documento`, `presupuestos/_row_actions`, `ventas/detalle`, `ventas/_row_actions`,
  `WhatsappEnvioController::documento()`, `ProcesarSeguimientos`, middleware `funcion:whatsapp` en
  las rutas de Seguimientos; pestaña.
- `depositos`: sólo la visibilidad de la pestaña.
- `mercadolibre_bot`: sólo en el bloque comentado de `MercadoLibreMensajeriaWebhookController::recibir()`
  y en `MercadoLibreSugerenciaTest`/`MercadoLibreBotConfiguracionTest`.
- `abonos`, `retenciones`, `ia`, `reportes_email`, `lector_codigo_barras`: **ningún uso**.

Producción (lectura): facturación, ML, Tiendanube, abonos, retenciones, depósitos y WhatsApp activas;
reportes_email, ia, lector y bot apagadas. Cuenta ML conectada, Tiendanube conectada sin modo sólo
lectura, WhatsApp conectada, un certificado fiscal activo (vence 02/08/2028), ML sin modo sólo lectura.

## R2 — Facturación electrónica: con qué reemplazar el switch

- **Decision**: `App\Support\FacturacionElectronica::habilitada()`: `CertificadoFiscal::activo() !== null`,
  memorizado en `request()->attributes` (mismo patrón que `activaEnRequest`). En `CompraController`
  se quita la condición (el CAE del proveedor es un dato a registrar, no una emisión).
- **Rationale**: sin certificado no se puede emitir; con certificado, la función siempre tiene que
  estar disponible. `puedeEnviarseAArca()` se evalúa por venta en el envío masivo (spec 109), de ahí
  la memoización.
- **Alternatives considered**: (a) quitar la condición y dejar que falle el emisor → el botón
  aparecería en una base sin certificado y fallaría siempre; (b) exigir además punto de venta → ya lo
  valida el emisor al enviar, no hace falta duplicarlo en la visibilidad.

## R3 — Mercado Libre y Tiendanube: ¿hace falta un interruptor nuevo?

- **Decision**: No. Se quitan los guards; quedan los chequeos que ya están inmediatamente después:
  ML → `MercadoLibreCuenta::conectada()` + `modo_solo_lectura`; Tiendanube → `estaCompleta()`, estado
  no `Caida` + `modo_solo_lectura`. `SincronizadorTiposPublicacion` conserva su chequeo de cuenta
  conectada. `ConversorOrdenAVenta` (ambos) convierte órdenes ya guardadas: el guard se quita sin
  reemplazo.
- **Rationale**: "cortar la integración" ya tiene dos herramientas en su propia pantalla
  (desconectar / sólo lectura). La opción `omitir_guard_funcion` de `ClienteMercadoLibre` queda sin
  sentido y se elimina junto con sus usos.
- **Alternatives considered**: agregar un "Pausar sincronización" en cada integración → no lo pidió
  nadie y duplica lo que ya hacen desconectar y sólo lectura.

## R4 — WhatsApp: "configurada" vs "conectada"

- **Decision**: visibilidad y rutas con `WhatsappConfiguracion::configuradaEnRequest()` (credenciales
  mínimas, `configurada()` de la spec 117, memo por request). Middleware nuevo
  `RequiereWhatsappConfigurada`, alias `whatsapp.configurada`, que reemplaza a `funcion:whatsapp`.
  `ProcesarSeguimientos` sale sin hacer nada si no está configurada.
- **Rationale**: `estado` pasa a `Caida` ante un error transitorio; usarlo para la visibilidad haría
  desaparecer botones y el menú de golpe. El envío ya informa el error de conexión.
- **Alternatives considered**: `conectada()` → descartado por lo anterior.
- **Ojo**: `instancia()` crea la fila si no existe. Para no escribir en un GET se usa
  `WhatsappConfiguracion::query()->find(1)?->configurada() ?? false`.

## R5 — Bot de Mercado Libre

- **Decision**: columna `ml_bot_configuracion.activo` (boolean, default false). La migración copia el
  valor de la fila `mercadolibre_bot`. La pantalla del bot suma un interruptor "Bot activo" en el
  mismo formulario que ya guarda por AJAX. El bloque comentado del webhook pasa a leer
  `MercadoLibreBotConfiguracion::actual()->activo`. El aviso "se maneja desde Funciones Avanzadas" se
  quita. `GuardarConfiguracionBotMercadoLibreRequest::authorize()` pasa a `esAdmin()` (la ruta ya está
  bajo `admin`).
- **Rationale**: el modelo de datos de la spec 033 había puesto el flag en `funciones_avanzadas`
  "para no duplicar fuente de verdad"; al desaparecer la tabla, la fuente de verdad natural es la
  configuración propia del bot.

## R6 — Migración y permisos

- **Decision**: `2026_12_09_000001_eliminar_funciones_avanzadas`:
  1. Si existe `ml_bot_configuracion` y no tiene `activo`, agregarla; copiar el valor de la fila
     `mercadolibre_bot` (o false).
  2. Si existe `funciones_avanzadas`: listar por consola (`echo`/`Log::info`) las filas con
     `disponible=1 AND activa=0` antes de borrar.
  3. `DELETE FROM permisos WHERE codigo='configuracion.funciones'` (los pivotes `permiso_rol` caen por
     `cascadeOnDelete`).
  4. `Schema::dropIfExists('funciones_avanzadas')`.
  `down()`: recrear la tabla con el esquema original y las 8 filas construidas (sin IA/Reportes/
  Lector) activas, `mercadolibre_bot` con el valor de `ml_bot_configuracion.activo`; quitar la
  columna `activo`; recrear el permiso.
- **Rationale**: producción no corre seeders (la spec 117 ya insertó su fila por migración); todo
  tiene que pasar por migración.
- Las migraciones viejas que insertan en `funciones_avanzadas` (p. ej. la de la fila `whatsapp` de la
  spec 117) se dejan como están: corren antes de esta y la tabla todavía existe.

## R7 — Configuración & Ajustes

- **Decision**: se quitan la pestaña "Funciones Avanzadas", los `d-none` condicionales y el
  `$funciones` del controlador; la primera pestaña (Depósitos) queda `active`. `configuracion-tabs.js`
  conserva sólo `?tab=<clave>` (sin el `.not('.d-none')`, ya no hace falta) y pierde el listener
  `configuracion:funcion-actualizada`. Se borran la vista standalone `configuracion/funciones.blade.php`,
  el parcial `configuracion/funciones/_tab.blade.php`, el modal `_modal_confirmar_desactivar_ml`, el
  JS `funciones-avanzadas.js` (y su entrada en `vite.config.js` si la tiene) y el pagelevel de
  `config/dz.php`.

## R8 — Ingresos → Mercado Libre / Tiendanube sin cuenta conectada

- Hoy esas pantallas listan las órdenes guardadas y no avisan si la cuenta no está conectada (con el
  switch apagado ni se veían).
- **Decision**: agregar un aviso chico arriba del listado ("La cuenta de … no está conectada —
  Configurar") cuando no hay conexión. En producción no se ve (ambas conectadas).

## R9 — Tests

- ~89 archivos de test activan funciones en `setUp` (`FuncionAvanzada::updateOrCreate(...)`,
  `(new FuncionAvanzadaSeeder)->run()`, `->update(['activa' => …])`). Limpieza mecánica: quitar esas
  líneas y los `use`. Los tests que comprueban "función apagada ⇒ bloqueo" se reescriben contra la
  condición nueva (sin cuenta conectada / sin certificado / WhatsApp sin configurar) o se borran si
  la condición ya tiene su propio test.
- Tests de Facturación que necesitaban la función activa ahora necesitan un `CertificadoFiscal`
  activo: helper en los traits existentes.
- Línea base: correr la suite completa en `main` antes de tocar nada y guardar la lista de fallas
  (la memoria del proyecto registra ~300 tests viejos que ya fallan); el criterio SC-004 es "sin
  fallas nuevas".
