# Implementation Plan: Laboratorio del bot de mensajería de Mercado Libre

**Branch**: `125-laboratorio-bot-ml` | **Date**: 2026-12-14 | **Spec**: [spec.md](spec.md)

## Summary

Construir el **cerebro del bot** (catálogo de casos + reglas de seguridad + clasificación por IA +
elección del texto fijo) como servicio reutilizable para los pasos 4 y 5, y dos **comandos de
laboratorio**: uno para probar mensajes sueltos y otro para correr el examen sobre las 132
conversaciones reales (leídas de una carpeta local fuera de git). La IA se consulta vía OpenRouter con
un cliente HTTP propio compatible con OpenAI. Nada se envía a Mercado Libre ni se escribe en datos de
negocio. Después se calibra hasta ≥ 95 % y 0 errores graves.

## Technical Context

**Language/Version**: PHP 8.2, Laravel 12

**Primary Dependencies**: cliente HTTP de Laravel (`Http`) contra la API compatible con OpenAI de
OpenRouter; consola de Artisan. No se usa `openai-php/client` para el bot (ver research R2).

**Storage**: ninguna tabla nueva. Configuración en `config/bot_mensajeria.php` (versionado). Datos del
examen y reportes en una carpeta local configurable fuera del repo (`BOT_LABORATORIO_DATOS`).

**Testing**: PHPUnit con `Http::fake` para la IA y archivos de examen inventados en un directorio
temporal.

**Target Platform**: máquina local del desarrollador (los comandos existen en producción pero no
hacen nada sin datos ni clave).

**Project Type**: web (Laravel monolito) — sólo servicios y comandos, sin vistas ni rutas.

**Performance Goals**: examen completo < 10 min (≈ 300 tandas, una llamada a la IA por tanda que no
resuelven las reglas).

**Constraints**: cero envíos a ML; cero escrituras en tablas de negocio; cero datos personales en el
repo y en `laravel.log`; tope de costo por corrida.

**Scale/Scope**: 132 conversaciones, ~300 tandas, 13 casos en el catálogo.

## Constitution Check

- **I. Documentación de dominio**: se actualizan `documentacion_principal_crm.md` §6.5 (laboratorio y
  catálogo como parte del módulo del bot) y `docs/bot_mensajeria_ml/` (catálogo, historial de
  corridas). `modelo_datos.md` no cambia (sin tablas nuevas); se deja constancia. ✅
- **II. Spec-driven**: cadena completa. ✅
- **III. Fiscal (ARCA)**: no se toca. ✅
- **IV. Testing**: no hay dinero, pero es la lógica que en el paso 5 va a contestar sola: reglas,
  variantes, tandas y puntaje con tests (FR-014). ✅
- **V. Convenciones Laravel + español**: servicios en `App\Services\MercadoLibre\Bot`, comandos
  `mensajeria:bot-probar` y `mensajeria:bot-examen`, nombres en español. ✅
- **Secretos**: la clave de OpenRouter sólo en `.env`; nunca en logs ni reportes. ✅

## Project Structure

### Documentation (this feature)

```text
specs/125-laboratorio-bot-ml/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── comandos.md          # firma y salida de los dos comandos
│   └── clasificador-ia.md   # pedido/respuesta a la IA
├── checklists/
│   ├── requirements.md
│   └── laboratorio.md
└── tasks.md
```

### Source Code (repository root)

```text
config/bot_mensajeria.php                     # IA (base, clave, modelo, umbral, tope), tandas, reglas, catálogo
app/Services/MercadoLibre/Bot/
├── CatalogoCasos.php                         # lee el catálogo de config; valida que no haya contactos en los textos
├── MensajeTanda.php / Tanda.php              # DTOs (texto, adjunto, fecha)
├── ContextoTanda.php                         # envío, botiquín, hay foto, humano reciente, casos ya atendidos
├── Decision.php                              # caso, modo, texto, acción, motivo, confianza, costo, error
├── ClasificadorIa.php                        # interfaz
├── ClasificadorIaCompatibleOpenAi.php        # Http → /chat/completions (OpenRouter), JSON estricto
├── ReglasSeguridad.php                       # riesgo / cierre / sólo foto / humano reciente / ya atendido
└── MotorDecision.php                         # reglas → IA → umbral → variante de texto
app/Services/MercadoLibre/Bot/Laboratorio/
├── DatosExamen.php                           # lee historial.jsonl, etiquetas.json, contexto.json
├── ArmadorDeTandas.php                       # parte una conversación en tandas (10 min, corta en mensaje de Pompei)
├── ExamenBot.php                             # recorre, decide, puntúa (acierto / error grave / falla IA)
└── ReporteExamen.php                         # guarda JSON en la carpeta local + resumen anónimo
app/Console/Commands/
├── BotProbar.php                             # mensajeria:bot-probar
└── BotExamen.php                             # mensajeria:bot-examen
tests/Feature/Bot/
├── ReglasSeguridadTest.php
├── MotorDecisionTest.php
├── ArmadorDeTandasTest.php
├── ExamenBotTest.php
└── ComandosLaboratorioTest.php
```

Fuera del repo (carpeta local `Desktop/contagram/datos_privados_bot_ml/`): `historial.jsonl` (ya
existe), `etiquetas.json` (generado de `clasificacion_manual.py`), `contexto.json` (extracción de sólo
lectura: tipo de envío y títulos por pack), `reportes/`.

**Structure Decision**: el cerebro queda en `App\Services\MercadoLibre\Bot` (junto a lo de la spec 033)
porque lo usan los pasos 4 y 5; lo exclusivo del laboratorio va en el subnamespace `Laboratorio`. El
generador de sugerencias de la spec 033 no se toca.

## Complexity Tracking

Sin violaciones de la constitución.
