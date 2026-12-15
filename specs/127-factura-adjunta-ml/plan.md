# Implementation Plan: Bot ML — factura adjunta en la sugerencia

**Branch**: `127-factura-adjunta-ml` | **Date**: 2026-12-15 | **Spec**: [spec.md](spec.md)

## Summary

Un servicio decide si la compra de la conversación tiene factura correcta. Si la tiene, la sugerencia de
factura sale con el texto nuevo y el PDF; si se aprueba después, un comando periódico crea una sugerencia
posterior. Al enviar se revalida, se sube el PDF a Mercado Libre y sale en el mismo mensaje.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JavaScript con jQuery

**Primary Dependencies**: módulo `App\Services\MercadoLibre\Bot` (125/126), `GeneradorPdf` (117),
`ClienteMercadoLibre`. Sin dependencias nuevas.

**Storage**: MySQL. Una columna en `ml_mensajes`, dos en `ml_sugerencias` y dos en `ml_respuestas_enviadas`; se rehace una columna generada.

**Testing**: PHPUnit sobre SQLite con `Http::fake`; migración y pantalla contra MySQL local.

**Target Platform**: VPS con cola y programador de tareas activos

**Project Type**: web (monolito Laravel)

**Performance Goals**: sugerencia posterior en menos de 10 min; enviar con factura en menos de 10 s en condiciones normales.

**Constraints**: cero envíos automáticos; 350 caracteres; PDF ≤ 25 MB; nada de contenido en los registros.

**Scale/Scope**: unas 2 facturas pedidas por día.

## Constitution Check

- **I. Documentación de dominio**: `documentacion_principal_crm.md` §6.5, `modelo_datos.md` §15 y
  `docs/bot_mensajeria_ml/` en este cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es un paso aparte. ✅
- **III. Fiscal (ARCA)**: sólo lee comprobantes aprobados y reutiliza su PDF; no engancha nada en la emisión (R5). ✅
- **IV. Testing**: se mandan documentos fiscales a terceros: tests de cada motivo, revalidación, no-envío y doble envío. ✅
- **V. Laravel + español**: FormRequest, permisos existentes, nombres en español. ✅
- **Reglas de diseño**: AJAX sin recarga, Toastr, PDF en el visor compartido (`AppPdf`), colores de la pantalla
  definidos el 15/12/2026. ✅
- **Fidelidad a Contagram**: módulo sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones.

## Project Structure

```text
specs/127-factura-adjunta-ml/
├── spec.md · plan.md · research.md · data-model.md · quickstart.md · tasks.md
├── contracts/factura-adjunta.md
└── checklists/ requirements.md · factura.md

database/migrations/2026_12_15_000003_factura_adjunta_en_mensajeria_ml.php
config/bot_mensajeria.php                                   # variantes de texto, palabras de corrección
app/Services/MercadoLibre/Bot/
├── FacturasDeLaCompra.php                                  # NUEVO: factura correcta o motivo (R3)
├── ResultadoFacturas.php                                   # NUEVO: lo que devuelve
├── SugerenciasDeFactura.php                                # NUEVO: posteriores (R5)
├── SugeridorMercadoLibre.php · ContextoReal.php · GestionesMercadoLibre.php · InformeSugerencias.php
app/Services/MercadoLibre/ClienteMercadoLibre.php           # subirArchivo()
app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php
app/Services/Documentos/GeneradorPdf.php                    # factura(): mismo PDF, otro nombre
app/Console/Commands/{BotFacturas,BotInforme}.php · bootstrap/app.php
app/Models/Integraciones/MercadoLibre{Sugerencia,RespuestaEnviada}.php
app/Http/Controllers/Mensajeria/{Conversacion,Sugerencia}Controller.php
app/Http/Requests/Mensajeria/EnviarRespuestaMercadoLibreRequest.php
app/Services/MercadoLibre/Mensajeria/RecepcionMensajeMercadoLibre.php # guarda y completa adjuntos (R10)
app/Http/Controllers/Mensajeria/AdjuntoController.php       # NUEVO
resources/views/mensajeria/index.blade.php · resources/js/mensajeria.js · routes/web.php
tests/Feature/Bot/ · tests/Feature/Mensajeria/
```

**Structure Decision**: `FacturasDeLaCompra` es el único lugar que decide qué factura corresponde; lo usan el
sugeridor, el comando, la pantalla y el envío, y lo va a usar el paso 5.

## Complexity Tracking

Sin violaciones de la constitución.
