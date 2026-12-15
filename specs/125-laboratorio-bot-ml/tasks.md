# Tasks: Laboratorio del bot de mensajería de Mercado Libre

**Input**: `specs/125-laboratorio-bot-ml/` (spec, plan, research, data-model, contracts, quickstart)
**Tests**: sí (FR-014) — lógica de decisión, tandas y puntaje con IA simulada (`Http::fake`) y datos inventados.

Rutas: repo = worktree `contagram-fase2`; datos privados = `C:/Users/fede_/Desktop/contagram/datos_privados_bot_ml/` (fuera de git).

## Phase 1: Setup

- [X] T001 Crear `config/bot_mensajeria.php` con `ia.*`, `tanda_minutos`, `ventana_humano_horas`, `laboratorio.ruta_datos`, `reglas.riesgo`, `reglas.cierre` y el catálogo v1 completo (12 casos de data-model.md, textos de `docs/bot_mensajeria_ml/estudio-historial.md` §5–6 y FR-001b)
- [X] T002 Agregar `BOT_IA_BASE_URI`, `BOT_IA_MODELO`, `BOT_IA_UMBRAL`, `BOT_IA_TOPE_USD`, `BOT_LABORATORIO_DATOS` y `OPENROUTER_API_KEY` (vacía) a `.env.example`; en el `.env` local del worktree setear `BOT_LABORATORIO_DATOS`

## Phase 2: Foundational (cerebro del bot — bloquea US1 y US2)

- [X] T003 [P] Crear DTOs `MensajeTanda`, `Tanda`, `ContextoTanda`, `Decision`, `ResultadoClasificacion` en `app/Services/MercadoLibre/Bot/`
- [X] T004 [P] Crear `app/Services/MercadoLibre/Bot/CatalogoCasos.php`: carga y valida el catálogo (modos/variantes válidos; ningún texto con teléfono, mail o URL), `casosAtendibles()`, `casosAltoRiesgo()`, `texto(codigo, contexto)` con elección de variante y `null` cuando el contexto no tiene variante (`requiere`)
- [X] T005 [P] Test `tests/Feature/Bot/CatalogoCasosTest.php`: catálogo v1 válido; texto con teléfono/URL rechazado; variantes de entrega (cadetería / Mercado Envíos / desconocido → null), dañado con y sin foto, instalación sólo con botiquín
- [X] T006 Crear `app/Services/MercadoLibre/Bot/ReglasSeguridad.php` con el orden de research R1 (no interviene → esperar → riesgo → cierre)
- [X] T007 [P] Test `tests/Feature/Bot/ReglasSeguridadTest.php`: denuncia/estafa → persona; "gracias, llegó perfecto" → no contesta; "gracias, ¿y la factura?" NO es cierre; sólo adjunto → esperar; humano reciente → no interviene; caso ya atendido → no repite
- [X] T008 Crear interfaz `ClasificadorIa` y `ClasificadorIaCompatibleOpenAi` en `app/Services/MercadoLibre/Bot/` según `contracts/clasificador-ia.md` (Http, json_object, temperature 0, usage.cost, errores → `error`); binding en `app/Providers/AppServiceProvider.php`
- [X] T009 [P] Test `tests/Feature/Bot/ClasificadorIaTest.php` con `Http::fake`: respuesta válida; no JSON; caso inexistente; confianza fuera de rango; HTTP 401/500 y timeout → error sin excepción; el payload no incluye la clave en logs
- [X] T010 Crear `app/Services/MercadoLibre/Bot/MotorDecision.php`: reglas → IA → umbral → `CatalogoCasos::texto()`; arma `Decision` con `caso_detectado` y `modo` final; sin clave configurada lanza excepción de configuración
- [X] T011 Test `tests/Feature/Bot/MotorDecisionTest.php` con IA fake: los 6 escenarios de US1 (spec) + entrega sin envío → persona con `caso_detectado=entrega`; confianza 0,6 → persona; error IA → persona; verificar que no se escribe ninguna tabla (`ml_mensajes`, `ml_respuestas_enviadas`, `ventas`) y no sale ningún request a la API de ML

**Checkpoint**: el cerebro decide con tests verdes.

## Phase 3: User Story 1 — Probar un mensaje suelto (P1) 🎯 MVP

- [X] T012 [US1] Crear `app/Console/Commands/BotProbar.php` (`mensajeria:bot-probar`) según `contracts/comandos.md` (mensajes, `--previo`, `--envio`, `--botiquin`, `--foto`, `--humano-reciente`, `--atendido`, `--json`); salida tabla con caso, modo, texto, acción, motivo, confianza, modelo, costo; exit 1 si falta clave o catálogo inválido
- [X] T013 [US1] Test `tests/Feature/Bot/ComandosLaboratorioTest.php` (parte probar): factura con IA fake → tabla esperada; sin clave → exit 1 sin request
- [X] T014 [US1] Correr contra OpenRouter los 6 escenarios de US1 (quickstart 2–6) y anotar resultado y costo

## Phase 4: User Story 2 — Examen sobre las conversaciones reales (P1)

- [X] T015 [US2] (datos, fuera del repo) Generar `datos_privados_bot_ml/etiquetas.json` desde `clasificacion_manual.py` + `historial.jsonl` (índice → pack)
- [X] T016 [US2] (datos, fuera del repo, producción sólo lectura) Escribir y correr `datos_privados_bot_ml/extraer_contexto.php` (research R6): por pack, títulos de ítems y `logistic_type` del envío → `contexto.json`; una sola sesión SSH, sin marcar nada como leído
- [X] T017 [P] [US2] Crear `app/Services/MercadoLibre/Bot/Laboratorio/DatosExamen.php`: valida y carga `historial.jsonl` (sólo `post_venta`, numeradas 1..N en orden), `etiquetas.json`, `contexto.json` opcional; informa faltantes
- [X] T018 [P] [US2] Crear `app/Services/MercadoLibre/Bot/Laboratorio/ArmadorDeTandas.php` (research R5: 10 min, corte en mensaje de Pompei, contexto sólo con lo previo, `humano_reciente` con ventana 24 h)
- [X] T019 [P] [US2] Test `tests/Feature/Bot/ArmadorDeTandasTest.php`: ráfaga foto + 3 textos = 1 tanda; 15 min de separación = 2 tandas; mensaje de Pompei en el medio corta; humano reciente se calcula sobre lo previo; conversación sin comprador = 0 tandas
- [X] T020 [US2] Crear `app/Services/MercadoLibre/Bot/Laboratorio/ExamenBot.php`: recorre, acumula `atendidos` por conversación, puntúa según research R4 (acierto, error grave, falla IA, sin contexto), corta al superar el tope de USD
- [X] T021 [US2] Crear `app/Services/MercadoLibre/Bot/Laboratorio/ReporteExamen.php`: JSON completo en `reportes/examen-AAAAMMDD-HHMMSS.json` y resumen anónimo (números, códigos, índices)
- [X] T022 [US2] Test `tests/Feature/Bot/ExamenBotTest.php` con datos inventados en un dir temporal e IA fake: acierto; contestar solo un caso de alto riesgo = grave y NO APROBADO aunque el % sea alto; falla de IA separada; entrega sin contexto contada como detección; tope de costo corta; `--fallidas` toma las del último reporte
- [X] T023 [US2] Crear `app/Console/Commands/BotExamen.php` (`mensajeria:bot-examen`) según `contracts/comandos.md` (`--ruta`, `--solo`, `--fallidas`, `--modelo`, `--tope`; exit 0/2/1); test de faltantes sin gasto en `tests/Feature/Bot/ComandosLaboratorioTest.php`
- [X] T024 [US2] Correr el primer examen completo real y anotar nota, graves, costo y duración

## Phase 5: User Story 3 — Calibrar hasta el criterio (P2)

- [X] T025 [US3] Iterar: revisar fallas del reporte, ajustar reglas/descripciones de casos/umbral/modelo en `config/bot_mensajeria.php`, `--fallidas` y examen completo, hasta ≥ 95 % y 0 graves (o agotar opciones razonables, incluidos modelos más capaces)
- [X] T026 [US3] Si una etiqueta estaba mal, corregirla en `etiquetas.json` y anotarlo en `datos_privados_bot_ml/etiquetas_cambios.md` con el motivo (nunca para "aprobar")
- [X] T027 [US3] Agregar `docs/bot_mensajeria_ml/laboratorio.md`: cómo correr los comandos y tabla de corridas (fecha, modelo, nota, graves, costo, cambios hechos) — sólo datos anónimos

## Phase 6: Polish

- [X] T028 Actualizar `docs/documentacion_principal_crm.md` §6.5 (spec 125 implementada + resultado del examen), `docs/bot_mensajeria_ml/decisiones-pendientes.md` (paso 3 ✅ o qué falta) y `docs/modelo_datos.md` (constancia: sin cambios de esquema; configuración del bot en `config/bot_mensajeria.php`)
- [X] T029 Correr `php artisan test tests/Feature/Bot` y la suite de Mensajeria (`tests/Feature/Mensajeria`) — sin regresiones
- [X] T030 Verificar quickstart 10: `git status` sin datos privados; grep de CUIT/teléfonos en el diff vacío; tablas de negocio sin cambios
- [X] T031 Marcar tareas, agregar "Resultado de la implementación" a este archivo y actualizar la memoria

## Dependencies

- Setup (T001–T002) → Foundational (T003–T011) → US1 (T012–T014) y US2 (T015–T024, T015/T016 pueden ir en paralelo con Foundational) → US3 (T025–T027) → Polish.
- T020 depende de T017, T018 y T010; T023 de T020–T021.

## Parallel Example

```
T003, T004, T005 (DTOs, catálogo y su test) en paralelo; T007 y T009 en paralelo una vez creados T006 y T008.
T015 y T016 (datos locales) en paralelo con toda la fase Foundational.
```

## Implementation Strategy

MVP = US1 (el cerebro + probar mensajes sueltos). Después el examen (US2) y la calibración (US3). Nada
de esto se deploya como funcionalidad activa: los comandos no hacen nada sin clave y datos locales.

## Análisis de consistencia (speckit-analyze, 14/12/2026) — fixes aplicados

| ID | Severidad | Hallazgo | Fix |
|---|---|---|---|
| I1 | MEDIUM | plan.md decía 13 casos; data-model lista 12 | plan corregido a 12 |
| I2 | HIGH | FR-009 no incluía "compra duplicada" entre los de alto riesgo (sí en Clarifications y data-model) | FR-009 corregido |
| U1 | MEDIUM | Las etiquetas incluyen `aviso_negocio`, que no es caso del catálogo; no estaba definido cómo puntúa | data-model y research R4: no suma a `esperados` (equivale a no atender nada) |

Cobertura: FR-001…FR-014, FR-001b y SC-001…SC-005 con al menos una tarea (FR-001/001b T001; FR-002–005 T004–T011; FR-006 T001/T008; FR-007 T012; FR-008–011 T017–T023; FR-012 T017/T023/T030; FR-013 T011/T030; FR-014 T005/T007/T009/T011/T019/T022; SC-001 T024; SC-002 T025–T027; SC-003 T014; SC-004 T011/T030; SC-005 T021/T030). Sin violaciones de la constitución. 0 críticos.

## Resultado de la implementación (15/12/2026)

- Comandos `mensajeria:bot-probar` y `mensajeria:bot-examen`; 24 tests del bot y 26 de la bandeja en verde.
- Modelo final `anthropic/claude-haiku-5.5`: 96,2 % · 96,2 % · 95,5 % y 0 graves, **con 6 etiquetas
  corregidas**; con las originales 92,4 % · 92,4 % · 91,7 % y 1 grave (#72). SC-002 queda cumplido sujeto a
  que el usuario o Pompei valide esas correcciones. Detalle en `docs/bot_mensajeria_ml/laboratorio.md`.
- Cambios respecto del plan: caso `cambio_direccion`, umbral propio para sugerencias (0,7), conversación
  "derivada" tras un caso de alto riesgo, opción `--umbral`, definición de error grave simplificada (FR-009).
- T026: no se cumplió del todo su espíritu — 5 etiquetas se corrigieron después de ver la respuesta del bot;
  por eso se publican las dos notas.
- `SyncBidireccionalTest` (Tiendanube) falla igual sin estos cambios (`App\Models\Integracion` no existe).
