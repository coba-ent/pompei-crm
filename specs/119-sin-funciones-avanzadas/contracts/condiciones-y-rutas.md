# Contrato: condiciones, rutas y pantallas

## Rutas eliminadas

| Método | URI | Nombre | Después |
|---|---|---|---|
| GET | `/configuracion/funciones` | `configuracion.funciones.index` | 404 |
| PATCH | `/configuracion/funciones/{funcion}/estado` | `configuracion.funciones.estado` | 404 |

## Middleware

| Antes | Después |
|---|---|
| `funcion:whatsapp` (alias `funcion` → `RequiereFuncionAvanzada`) | `whatsapp.configurada` (→ `RequiereWhatsappConfigurada`): `abort_unless(WhatsappConfiguracion::configuradaEnRequest(), 404)` |

Aplica a los dos grupos de rutas de Seguimientos (`seguimientos/presupuesto/{presupuesto}` y
`seguimientos/*`).

## Helpers

```text
App\Support\FacturacionElectronica::habilitada(): bool
    true si hay un CertificadoFiscal activo. Memo en request()->attributes.

App\Models\Integraciones\WhatsappConfiguracion::configuradaEnRequest(): bool
    WhatsappConfiguracion::query()->find(1)?->configurada() ?? false. Memo en request()->attributes.
    No crea la fila (a diferencia de instancia()).
```

## Comportamiento por punto de uso

| Punto | Antes | Después |
|---|---|---|
| `Venta::puedeEnviarseAArca()` | `FuncionAvanzada::activa('facturacion_electronica')` | `FacturacionElectronica::habilitada()` |
| `NotaCreditoDebito::puedeEnviarseAArca()` | ídem | ídem |
| `NotaCreditoDebitoController::emitirComprobanteFiscalNota()` | ídem → `null` | ídem → `null` |
| `CompraController::registrarComprobanteFiscalProveedor()` | `empty(cae) \|\| !función` → no registra | `empty(cae)` → no registra |
| `ClienteMercadoLibre::peticion()` | bloquea con "función desactivada" | sin ese bloqueo; sigue: sólo lectura → cuenta conectada |
| `ClienteTiendanubeRest::escribir()` | bloquea con "función desactivada" | sin ese bloqueo; sigue: sólo lectura |
| Sincronizadores ML/TN | `bloquear('función desactivada')` | se quita; siguen los chequeos de conexión |
| `ConversorOrdenAVenta` ML/TN | rechazo `bloqueada` | se quita |
| `WhatsappEnvioController::documento()` | `abort_unless(función, 404)` | `abort_unless(configuradaEnRequest(), 404)` |
| `ProcesarSeguimientos::handle()` | "La función WhatsApp está inactiva." | "WhatsApp no está configurado." |
| Vistas de venta/presupuesto, layout, sidebar (WhatsApp) | `activaEnRequest('whatsapp')` | `WhatsappConfiguracion::configuradaEnRequest()` |
| Sidebar Ingresos → ML / Tiendanube | `activa` | siempre (dentro de `@can('ventas.ver')`) |
| Webhook ML (código comentado) | fila `mercadolibre_bot` | `MercadoLibreBotConfiguracion::actual()->activo` |

## Pantallas

- **Configuración & Ajustes**: pestañas Depósitos (activa por defecto), Mercado Libre, Tiendanube,
  Facturación Electrónica, WhatsApp, Ventas, Vendedores; todas visibles; `?tab=<clave>` abre la pedida.
- **Configuración → Mercado Libre → Bot**: interruptor "Bot activo" (form-switch) en el formulario
  existente; `PUT configuracion/mercadolibre/bot` acepta `activo` (`boolean`) además de
  `instrucciones_tono`; respuesta JSON + toast sin recarga.
- **Ingresos → Mercado Libre / Tiendanube**: aviso con link a Configuración cuando la integración no
  está conectada.
- **Roles**: el texto del módulo Configuración queda "Configuración & Ajustes (Empresa, Usuarios,
  Roles, Importación, Ajustes)".
