# Implementation Plan: Reclamos que avanzan solos y bandeja simple

**Branch**: `136-reclamos-bot-bandeja-simple` | **Date**: 2026-12-29 | **Spec**: [spec.md](spec.md)

## Summary

Tres frentes sobre lo que ya existe (specs 124–135):

1. **Bandeja**: los tres botones de estado pasan a ser pestañas Preguntas / Post-venta / Reclamos; se quita el menú
   "Filtros"; un estado único por fila calculado en el servidor (`EstadoBandeja`), lo "Para responder" primero; la
   pestaña Reclamos lista `ml_reclamos` y abre la ficha en el panel derecho. En la conversación, un solo recuadro del
   bot y sólo cuando hay que intervenir. Los "gracias" se resuelven solos.
2. **Reclamos**: primer contacto automático del bot (mapa motivo × zona, sin IA, apagado al llegar), acciones de
   plata propuestas por el bot y ejecutadas por una persona con permiso nuevo, revisión de la devolución, webhook
   `claims`/`claims_actions`.
3. **Zona del envío** (Flex / Mercado Envíos) guardada en `ml_ordenes` y usada en los textos de "dañado" y del
   primer contacto, y a la vista en la conversación.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS (jQuery + DataTables + Bootstrap 5, Vite)
**Primary Dependencies**: yajra/laravel-datatables (ya usado), Toastr del template, `ClienteMercadoLibre`
**Storage**: MySQL/MariaDB (producción), SQLite en tests
**Testing**: PHPUnit Feature con `Http::fake` (ML) — patrón de `tests/Feature/Bot/Automatico` y `tests/Feature/Reclamos`
**Target Platform**: VPS (Laravel + cola `database` + scheduler)
**Project Type**: web (monolito Blade)
**Performance Goals**: la bandeja calcula los contadores de las tres pestañas en < 300 ms con ~2.000 conversaciones
  y ~100 reclamos; el webhook responde en < 200 ms (todo lo pesado va a la cola).
**Constraints**: ningún mensaje ni acción de plata sin las comprobaciones; lo automático nuevo llega apagado; MySQL
  estricto (ONLY_FULL_GROUP_BY) — las consultas nuevas sin `GROUP BY` ambiguos; nada de toasts por lo que llega solo.
**Scale/Scope**: ~15 reclamos/mes, ~300 conversaciones/mes.

## Constitution Check

| Principio | Estado |
|---|---|
| I. Docs de dominio como fuente de verdad | Se actualizan `documentacion_principal_crm.md` (entrada Spec 136, §7.aa) y `modelo_datos.md` §15 antes de tasks. |
| II. Spec-driven | Cadena completa specify→analyze. |
| III. Corrección fiscal | No toca ARCA ni comprobantes. |
| IV. Testing donde hay dinero | Las acciones de plata (devolución, reembolso parcial, devolver dinero) y el primer contacto llevan tests Feature por cada rama de exclusión y de error. |
| V. Convenciones Laravel + español | Servicios en `App\Services\MercadoLibre\Reclamos`, nombres en español. |
| Diseño obligatorio CLAUDE.md | Listados por DataTables AJAX (la bandeja ya lo es; la pantalla de Reclamos sigue igual). La bandeja es una lista de chat sin columnas visibles: igual que desde la spec 124, no lleva `stateSave`/colvis/colReorder (no hay columnas que mostrar ni reordenar, y el estado no debe recordarse: spec 129) — excepción ya vigente, no nueva; modales + AJAX + toasts sólo para acciones de la persona; sin `input type=date`; Select2 no aplica (los porcentajes son botones/radios, lista corta fija de ML). |

Sin violaciones.

## Project Structure

### Documentation (this feature)

```text
specs/136-reclamos-bot-bandeja-simple/
├── spec.md · plan.md · research.md · data-model.md · quickstart.md
├── contracts/ (bandeja.md, reclamo-acciones.md, primer-contacto.md, webhook-claims.md)
├── checklists/ (requirements.md, reclamos.md)
└── tasks.md
```

### Source Code (repository root)

```text
database/migrations/2026_12_29_000002_reclamos_bot_bandeja_simple.php   # columnas + tabla ml_reclamo_acciones + permiso
config/bot_mensajeria.php                       # 'reclamos' => grupos (reason_id → grupo), textos, tope; 'danado' textos por zona
app/Models/Integraciones/
  MercadoLibreReclamo.php                       # grupo(), casts nuevos, acciones()
  MercadoLibreReclamoAccion.php                 # nuevo
  MercadoLibreOrden.php                         # zona()
  MercadoLibreConversacion.php                  # resuelta_por_bot
  MercadoLibreBotConfiguracion.php              # primer contacto: interruptor + textos
app/Services/MercadoLibre/
  ZonaEnvio.php                                 # nuevo: lee /shipments/{id}, guarda en ml_ordenes
  Mensajeria/EstadoBandeja.php                  # nuevo: estado único + motivo de derivación + orden
  Mensajeria/FiltrosBandeja.php                 # pestaña (reemplaza estado/tipo/gestión)
  Reclamos/GruposReclamo.php                    # nuevo: reason_id/texto → grupo
  Reclamos/PrimerContactoReclamo.php            # nuevo: decide, relee, envía, registra
  Reclamos/AccionesReclamo.php                  # nuevo: propuestas + ejecutar (candado, permiso, relectura)
  Reclamos/SincronizadorReclamos.php            # releerPorId(); dispara primer contacto
  Reclamos/RespuestaReclamo.php                 # admite envío del bot (sin usuario)
  Reclamos/FichaReclamo.php                     # propuesta, acciones disponibles, primer contacto
  Bot/SugeridorMercadoLibre.php                 # "gracias" → resolver solo; texto dañado por zona
app/Jobs/
  EvaluarPrimerContactoReclamo.php              # nuevo (tries=1)
  ReleerReclamoMercadoLibre.php                 # nuevo (webhook)
app/Http/Controllers/
  Mensajeria/ConversacionController.php         # datatable por pestaña + contadores
  Mensajeria/ReclamoController.php              # bandeja (lista de la pestaña), acciones, ofertas
  Integraciones/MercadoLibreBotConfiguracionController.php  # interruptor + textos del primer contacto
  Integraciones/MercadoLibreMensajeriaWebhookController.php # topics claims / claims_actions
app/Http/Requests/Mensajeria/EjecutarAccionReclamoRequest.php · RevisarDevolucionRequest.php
app/Http/Requests/Configuracion/GuardarPrimerContactoReclamosRequest.php
resources/views/mensajeria/index.blade.php      # pestañas, sin Filtros, recuadro único
resources/views/mensajeria/partials/reclamo-ficha.blade.php  # propuesta + acciones + modales
resources/views/configuracion/mercadolibre/_tab_bot.blade.php # tarjeta "Reclamos"
resources/js/mensajeria.js · reclamo-ficha.js · configuracion-bot.js
routes/web.php · database/seeders/PermisoSeeder.php
tests/Feature/Mensajeria/BandejaPestanasTest.php · ResolverGraciasTest.php
tests/Feature/Reclamos/PrimerContactoReclamoTest.php · AccionesReclamoTest.php · RevisionDevolucionTest.php · WebhookReclamosTest.php
tests/Feature/MercadoLibre/ZonaEnvioTest.php · tests/Feature/Bot/DanadoPorZonaTest.php
tests/Feature/Mensajeria/FiltrosBandejaTest.php (se reescribe para pestañas) · tests/Feature/MercadoLibreBotConfiguracionTest.php
```

**Structure Decision**: monolito existente; se extiende lo de specs 124–135 sin módulos nuevos.

## Diseño

### Bandeja (contracts/bandeja.md)

- `GET mensajeria/datatable?pestana=preguntas|post_venta` (conversaciones) y `GET mensajeria/reclamos/bandeja`
  (reclamos) devuelven filas en el mismo formato de tarjeta. Las dos respuestas traen `contadores`
  `{preguntas, post_venta, reclamos}` para pintar los tres botones en cada recarga.
- `EstadoBandeja` calcula por conversación: `para_responder` (bool), `estado` (clave), `motivo` (texto corto). Para
  ordenar en SQL: columna calculada con `CASE` sobre `ml_conversaciones.estado`, `bloqueo_ml` y una subconsulta de
  "tiene respuesta en camino" (sugerencia `generando` o `automatica = programada` no reemplazada). El motivo se arma en
  PHP para la página visible (máx. 25 filas), con la última sugerencia vigente ya cargada (`with`).
- Bloqueada por reclamo (`bloqueo_ml` ∈ reclamo/mediación) → no es "para responder" (cuenta en Reclamos).
- El orden: `para_responder DESC, ultimo_mensaje_en DESC`. Reclamos: `espera_a_pompei DESC`, urgencia (scope
  existente) y `novedad_en/abierto_en DESC`.
- Front: los tres botones reusan `.mensajeria-estados` (mismas clases), `data-pestana`. Cambiar de pestaña cambia
  `ajax.url` de la misma DataTable y la recarga (`stateSave` no aplica a esta tabla, ya vacía de controles). Al elegir
  una fila de Reclamos, el panel derecho pinta la ficha (`ReclamoFicha.enPanel(id, $panel)`, reutilizando el partial
  del modal). Se borra el dropdown Filtros y su JS.
- Pestaña inicial: el endpoint `mensajeria/contadores` (liviano) se consulta al cargar; o el primer `datatable` sin
  pestaña responde la pestaña elegida (`pestana_elegida`). Se elige lo segundo: una sola llamada.

### Conversación

- `show` agrega `estado_bandeja` (`para_responder`, `motivo`) y `zona` (texto). El JS:
  - si no es para responder: oculta `#mensajeria-sugerencia` completo (sugerencias y "lo que había encontrado");
  - si es: muestra sólo la sugerencia vigente más reciente (o el botón "Pedir sugerencia") con el motivo como título.
- Gestiones: se mantiene el componente de spec 130 pero colapsado por defecto en una línea de etiquetas (`<details>`).

### Resolver los "gracias" (FR-015)

En `SugeridorMercadoLibre`, cuando el resultado final es `SIN_ACCION` por *cierre* (no por "ya la contestaron") y el
área tiene la respuesta automática prendida (`preguntas_automaticas` o `postventa_automatica()`), y la conversación
sigue pendiente con ese mensaje como último: `resuelta_en = now()`, `resuelta_por = null`, `resuelta_por_bot = true`,
`resuelta_mensaje_id = último`, `estado = resuelta`. Si después llega otro mensaje, `recalcularEstado` ya la vuelve a
pendiente. Se registra en `ml_operaciones_log` (operación `bot_resolvio_conversacion`).

### Zona (FR-013/014)

`ZonaEnvio::de(MercadoLibreOrden)`: si `envio_logistica` está vacío y hay `payload.shipping.id`, `GET /shipments/{id}`
y guarda `envio_logistica` (`logistic_type`), `envio_provincia`, `envio_localidad`, `envio_leido_en`. Devuelve
`flex|mercado_envios|desconocida` + texto. Para un pack con varias órdenes: si las zonas difieren → desconocida. Si
ML falla: desconocida, sin guardar (reintenta la próxima vez, máximo una vez por hora por orden vía cache).

### Primer contacto (contracts/primer-contacto.md)

- `CatalogoCasos::texto` suma la zona: `ContextoTanda` lleva `zona` (de `ZonaEnvio::deConversacion`) y el caso `danado`
  elige `flex`/`mercado_envios`/`default`; `validar()` acepta esas variantes y sigue controlando los 350 caracteres
  (con `agregado_sin_foto` sólo sobre `flex` y `default`).
- `GruposReclamo::de(MercadoLibreReclamo)`: `config('bot_mensajeria.reclamos.grupos')` mapea prefijos/ids de
  `reason_id` a `arrepentimiento|danado|diferente|no_recibido`; respaldo por palabras en `motivo_texto`/`problema`.
- `SincronizadorReclamos::procesar` al terminar, si el reclamo es nuevo o cambió y está abierto, despacha
  `EvaluarPrimerContactoReclamo` (afterCommit). El job usa `PrimerContactoReclamo::evaluar`:
  1. interruptor + bot encendidos; `abierto_en >= primer_contacto_en`;
  2. tipo ∈ {mediations, returns}; etapa `claim`; acción `send_message_to_complainant`;
  3. sin mensajes de Pompei (`remitente_rol = respondent`) y `primer_contacto_estado` vacío;
  4. grupo con texto para la zona; tope del día (30);
  5. relee el reclamo (`releer`) y repite 1–4; envía por `RespuestaReclamo::enviarComoBot` (sin usuario, sin
     adjuntos, receiver `complainant`), y guarda `primer_contacto_estado = enviado|fallido|no_sale`,
     `primer_contacto_en`, `primer_contacto_motivo`.
  Candado por reclamo; idempotente.

### Acciones de plata (contracts/reclamo-acciones.md)

- `AccionesReclamo::propuestas(reclamo)`: lista ordenada según grupo, filtrada por `acciones` del vendedor.
- `POST mensajeria/reclamos/{id}/acciones/{accion}` con `permiso:mensajeria.reclamos.resolver`. Acciones:
  `aceptar_devolucion` → `POST /post-purchase/v1/claims/{id}/expected-resolutions/allow-return`;
  `reembolso_parcial` (`porcentaje`) → `POST .../expected-resolutions/partial-refund {percentage}` (valida contra
  `GET .../partial-refund/available-offers`, nunca 100);
  `devolver_dinero` → `POST .../expected-resolutions/refund`;
  `revision_ok` / `revision_falla` (`motivo`, `mensaje`, `fotos[]`) → `POST /post-purchase/v1/returns/{return_id}/return-review`
  (fotos vía `POST /post-purchase/v1/claims/{id}/returns/attachments`; `return_id` de `GET /post-purchase/v2/claims/{id}/returns`).
- `GET mensajeria/reclamos/{id}/ofertas-reembolso` y `GET .../motivos-revision` (lectura, mismo permiso).
- Flujo: candado `ml:reclamo:accion:{id}` → `releer` → acción sigue en `acciones` → llamada → registrar
  `ml_reclamo_acciones` (ok/error) → `releer` → respuesta JSON con ficha nueva. Errores de ML traducidos.

### Webhook (contracts/webhook-claims.md)

Topics `claims` y `claims_actions`: `resource` trae `/post-purchase/v1/claims/{id}` (o el id). Se audita como hoy y se
encola `ReleerReclamoMercadoLibre(claimId)` → `SincronizadorReclamos::releerPorId` (GET del reclamo + `procesar`).
`user_id` de la notificación distinto de la cuenta conectada → se ignora.

### Configuración

Tarjeta "Reclamos" en la pestaña del bot: interruptor (modal de confirmación como el de post-venta) y los textos por
grupo/zona en textareas (máx. 2000), guardados por AJAX con toast. Defaults desde config; lo guardado en
`ml_bot_configuracion.reclamos_textos` (json) los pisa.

## Complexity Tracking

Sin violaciones de la constitución.
