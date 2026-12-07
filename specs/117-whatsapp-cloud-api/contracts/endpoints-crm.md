# Contrato: endpoints internos del CRM (spec 117)

Todas las respuestas son JSON (`{ok, mensaje?, …}`), errores de validación 422 con `errors` estándar de
Laravel. Nunca se devuelven `access_token`, `app_secret` ni PIN.

## Configuración — prefijo `configuracion/whatsapp`, nombre `configuracion.whatsapp.*` (acceso Admin del grupo Configuración)

| Método | Ruta | Nombre | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `estado` | `.estado` | — | `{estado, ultimo_error, numero_visible, nombre_visible, estado_nombre, estado_numero, calidad, limite_mensajeria, verificada_en, ultimo_webhook_en, credenciales:{phone_number_id, waba_id, app_id, version_api, app_secret_mascara, access_token_mascara}, webhook:{url, verify_token}}` |
| PUT | `configuracion` | `.guardar` | `phone_number_id, waba_id, app_id, version_api, app_secret?, access_token?` (vacíos = conservar) | `{ok, mensaje}` + estado `no_configurada` hasta probar |
| POST | `probar` | `.probar` | — | `{ok, estado, …datos del número}` o `{ok:false, mensaje}` |
| POST | `verify-token/regenerar` | `.regenerarVerifyToken` | — | `{ok, verify_token}` |
| POST | `registrar-numero` | `.registrarNumero` | `pin` (6 dígitos) | `{ok, mensaje}` |
| POST | `plantillas/sincronizar` | `.plantillas.sincronizar` | — | `{ok, total, plantillas:[…]}` |
| GET | `plantillas` | `.plantillas` | — | `{plantillas:[{id, nombre, idioma, categoria, estado, tipo_encabezado, variables, motivo_rechazo}]}` |
| POST | `plantillas/sugeridas/{uso}` | `.plantillas.crearSugerida` | — | `{ok, mensaje, plantilla}` (422 si ya existe con ese nombre/idioma) |
| GET | `usos` | `.usos` | — | `{usos:[{uso, etiqueta, datos:[{clave, etiqueta}], plantilla_id, mapa_variables, listo, motivo}]}` |
| PUT | `usos/{uso}` | `.usos.asignar` | `plantilla_id, mapa_variables{var:dato}` | `{ok, uso}`; 422 si plantilla no aprobada / sin DOCUMENT / variables sin mapear / dato ajeno al uso |
| POST | `mensaje-prueba` | `.mensajePrueba` | `telefono, plantilla_id` (aprobada; si tiene variables se completan con "Prueba"; si tiene encabezado DOCUMENT se usa el PDF de ejemplo) | `{ok, mensaje}` |
| POST | `historial/data` | `.historial.data` | parámetros DataTables + `estado?`, `desde?`, `hasta?` (ISO) | DataTables JSON, **sólo salientes** (los entrantes se guardan pero no se listan: sin bandeja en esta spec): fecha, documento (link), cliente, teléfono, plantilla, usuario, estado (badge), error |

## Envío de documentos — prefijo `whatsapp/documentos/{tipo}/{id}`, nombre `whatsapp.documentos.*`

`{tipo}` ∈ `venta`, `presupuesto` (resuelto por `DocumentosEnviables`; tipo desconocido → 404). Permiso
según tipo (`ventas.ver` / `presupuestos.ver`) chequeado en el controlador; función `whatsapp` inactiva → 404.

| Método | Ruta | Nombre | Cuerpo | Respuesta |
|---|---|---|---|---|
| GET | `/` | `.contexto` | — | `{listo, motivo?, url_configuracion? (sólo Admin), telefonos:[{origen:"Celular del cliente", valor_original, e164, seguro}], telefono_propuesto, vista_previa:{archivo_nombre, cuerpo}, envios_anteriores:[{fecha, telefono, usuario, estado, estado_etiqueta, error}]}` |
| POST | `/enviar` | `.enviar` | `telefono` (E.164: `^\+[1-9]\d{7,14}$`), `guardar_en_cliente` (bool) | 200 `{ok:true, mensaje:"Enviado — esperando confirmación de entrega", envio:{…}}` · 200 `{ok:false, mensaje}` si Meta rechazó (queda registrado `fallido`) · 409 si ya hay un envío en curso del mismo documento (lock) · 422 validación / no listo |

## Webhook

Ver [webhook-meta.md](webhook-meta.md).

## UI

- Menús de fila: `ventas/_row_actions.blade.php` y `presupuestos/_row_actions.blade.php` suman, en el
  bloque de Ver/Imprimir, `<a class="dropdown-item js-whatsapp-enviar" data-tipo="venta" data-id="…">Enviar por WhatsApp</a>`
  sólo si la función `whatsapp` está activa (consulta cacheada por request).
- Detalle: `ventas/detalle` y `presupuestos/documento` suman el botón con las mismas clases/atributos.
- `resources/js/whatsapp-envio.js` (cargado en layout o por pagelevel en Ventas/Presupuestos) escucha
  `.js-whatsapp-enviar` por delegación, abre `#modal-whatsapp-enviar`, pide `.contexto`, arma Select2
  de teléfonos (con `tags` para escribir uno nuevo, `dropdownParent` = modal), renderiza vista previa y
  envíos anteriores, y envía con el botón bloqueado hasta la respuesta.
