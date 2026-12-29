# Implementation Plan: Bot ML — respuesta automática de post-venta

**Branch**: `135-respuesta-automatica-postventa-ml` | **Date**: 2026-12-29 | **Spec**: [spec.md](spec.md)

## Summary

Interruptor general "Responder sola la post-venta" más uno por caso atendible en la pestaña del bot. Prendidos (y con
el bot encendido), la sugerencia lista de ese caso se manda sola apenas está, después de volver a leer la conversación
en Mercado Libre y de comprobar todo de nuevo; con la factura aprobada va el PDF, y la factura aprobada después del
pedido también sale sola. Mismo patrón programar/resolver de la spec 133. Ver [research.md](research.md).

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JS con jQuery (Vite).
**Primary Dependencies**: `SugeridorMercadoLibre::guardar`, `SugerenciasDeFactura`, `EnvioRespuestaMercadoLibre`,
`RelectorConversaciones`, `GestionesMercadoLibre`, `InformeSugerencias`, `BotInforme`, cola de Laravel.
**Storage**: MariaDB / SQLite (tests). Columnas nuevas en `ml_bot_configuracion` ([data-model.md](data-model.md)).
**Testing**: PHPUnit con `PreparaBot`/`PreparaFactura`, `IaFalsa`, `Http::fake`, `Queue::fake`.
**Target Platform**: VPS (cola, scheduler).
**Project Type**: web (Laravel + Blade NexaDash).
**Performance Goals**: SC-001 — sale en menos de 2 minutos del último mensaje.
**Constraints**: nunca con un interruptor apagado; nunca a una conversación contestada o bloqueada; tope 50/día;
textos de compradores fuera de los logs.
**Scale/Scope**: decenas de mensajes post-venta por día.

## Constitution Check

- **I. Documentación**: entrada de la spec 135 en `documentacion_principal_crm.md` y `modelo_datos.md` §15 en este
  cambio. ✅
- **II. Spec-driven**: cadena completa; el usuario pidió implementar a continuación. ✅
- **III. Fiscal**: no emite ni modifica comprobantes; sólo adjunta facturas ya aprobadas (controles de la 127). ✅
- **IV. Testing**: envío sin intervención humana → un test por exclusión (US3), de una sola vez, y de la factura. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: switches + modal Bootstrap + AJAX + Toastr, sin recargar; sin campanita/toasts por lo que
  el bot manda solo. ✅
- **Fidelidad a Contagram**: sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones.

## Project Structure

```text
specs/135-respuesta-automatica-postventa-ml/  spec, plan, research, data-model, quickstart, contracts/, checklists/, tasks

database/migrations/2026_12_29_000001_respuesta_automatica_postventa_ml.php   (nueva)
config/bot_mensajeria.php                                   (postventa.automaticas.tope_por_dia = 50)
app/Models/Integraciones/MercadoLibreBotConfiguracion.php   (postventaAutomatica(), casoAutomatico(), cambiar…)
app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPostventa.php   (nueva)
app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomaticaPreguntas.php   (enviadasHoy sólo preguntas)
app/Jobs/EnviarRespuestaAutomaticaPostventa.php             (nuevo)
app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php     (programar después de guardar)
app/Services/MercadoLibre/Bot/SugerenciasDeFactura.php      (programar la factura aprobada después)
app/Services/MercadoLibre/Bot/GestionesMercadoLibre.php     (facturaEnviada ?int)
app/Services/MercadoLibre/Mensajeria/RelectorConversaciones.php  (releerUna)
app/Services/MercadoLibre/Bot/InformeSugerencias.php        (automaticas por área, resumenCaso, excluir enviadas solas)
app/Console/Commands/BotInforme.php                         (línea post-venta, guardar postventa)
app/Services/MercadoLibre/Bot/DatosConfiguracionBot.php     (datos de la tarjeta)
app/Http/Requests/Mensajeria/GuardarPostventaAutomaticaRequest.php (nueva)
app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php (2 acciones)
routes/web.php                                              (2 PUT)
resources/views/configuracion/mercadolibre/_tab_bot.blade.php (tarjeta de casos con switches + modal)
resources/js/configuracion-bot.js                           (switches)
tests/Feature/Bot/Automatico/*Postventa*.php                (nuevos)
```

**Structure Decision**: `Bot/Automatico` junto a la clase de preguntas, patrón programar/resolver.

## Complexity Tracking

Sin violaciones que justificar.
