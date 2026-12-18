# Implementation Plan: Bot ML — respuesta automática fuera de horario

**Branch**: `131-respuesta-fuera-horario-ml` | **Date**: 2026-12-18 | **Spec**: [spec.md](spec.md)

## Summary

Cuando el bot analiza una pregunta de publicación y no encuentra la respuesta, si entró fuera del horario de
atención se programa un trabajo de cola. A los 10 minutos vuelve a comprobar todo, consulta la pregunta en Mercado
Libre y, si sigue abierta, manda el texto fijo por el circuito de envío de siempre, sin usuario. Apagada, anota
"habría salido". El horario y el texto se editan en la configuración del bot.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12; JavaScript con jQuery

**Primary Dependencies**: `App\Services\MercadoLibre\Bot`, `EnvioRespuestaMercadoLibre`, `ClienteMercadoLibre`, cola
de Laravel, API pública ArgentinaDatos (feriados, ya usada por la spec 123). Sin paquetes nuevos.

**Storage**: MySQL/MariaDB; columnas nuevas en 4 tablas (ver [data-model.md](data-model.md)).

**Testing**: PHPUnit con SQLite, `Http::fake`, `Carbon::setTestNow`, `Queue::fake` y cola `sync`; navegador contra
MySQL local con la salida a internet cortada.

**Target Platform**: VPS con `contagram-queue.service` activo.

**Project Type**: web (monolito Laravel)

**Performance Goals**: envío antes de los 15 minutos de la pregunta (espera de 10 + cola).

**Constraints**: nunca en horario, nunca en post-venta ni compras, nunca sobre una pregunta ya contestada, una sola
vez por pregunta, máximo una por comprador y publicación cada 12 h, tope de 30 por día; sin costo de IA nuevo.

**Scale/Scope**: unas 3 preguntas por día; cuántas caen fuera de horario lo dice el modo prueba.

## Constitution Check

- **I. Documentación**: documento principal (§6.5 del bot) y modelo de datos §15 en este mismo cambio. ✅
- **II. Spec-driven**: cadena completa; implementar es un paso aparte. ✅
- **III. Fiscal**: no toca comprobantes. ✅
- **IV. Testing**: es un envío público sin intervención humana: tests de cada exclusión (US2), de una sola vez
  por pregunta y de que en horario no sale nada. ✅
- **V. Laravel + español**. ✅
- **Diseño (CLAUDE.md)**: guarda por AJAX con Toastr; sin tablas ni selects nuevos; nada de toasts por lo que el
  bot manda solo. ✅
- **Fidelidad a Contagram**: sin informe relevado; diseño propio. ✅

Revisado después del diseño: sin violaciones. El cambio de la decisión de la spec 128 está pedido por el usuario y
documentado en la spec.

## Project Structure

```text
database/migrations/2026_12_18_000001_respuesta_fuera_horario_ml.php
config/bot_mensajeria.php                               # bloque `fuera_horario`
app/Services/FeriadosNacionales.php                     # extraído de AgendaBloqueoController (R3)
app/Services/MercadoLibre/Bot/FueraHorario/
├── HorarioAtencion.php                                 # fueraDeHorario(), enPalabras(), franjas()
└── RespuestaFueraHorario.php                           # programar(), resolver() — las reglas de FR-001
app/Jobs/EnviarRespuestaFueraHorario.php
app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php  # llama a programar() (R1)
app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php   # usuario null + automatica (R4)
app/Services/MercadoLibre/Bot/InformeSugerencias.php · app/Console/Commands/BotInforme.php
app/Models/Integraciones/{MercadoLibreBotConfiguracion,MercadoLibreSugerencia,MercadoLibreMensaje,MercadoLibreRespuestaEnviada}.php
app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php
app/Http/Requests/GuardarFueraHorarioBotRequest.php
app/Http/Controllers/AgendaBloqueoController.php        # usa FeriadosNacionales
app/Http/Controllers/Mensajeria/ConversacionController.php   # `automatica` en cada mensaje
routes/web.php
resources/views/configuracion/mercadolibre/bot.blade.php · resources/js/configuracion-bot-fuera-horario.js
resources/js/mensajeria.js · public/css/contagram-custom.css
tests/Feature/Bot/FueraHorario/ · tests/Unit/HorarioAtencionTest.php
```

**Structure Decision**: carpeta propia dentro del bot. `RespuestaFueraHorario` concentra las reglas para que el
trabajo sólo cargue la sugerencia y la delegue; así cada exclusión se prueba sin la cola.

## Complexity Tracking

Sin violaciones.
