# Tasks: Bot ML — sugerencias en producción

**Input**: spec.md, plan.md, research.md, data-model.md, contracts/

**Tests**: incluidos (son mensajes a clientes reales; plan, principio IV).

## Phase 1: Setup

- [X] T001 Migración que amplía `ml_sugerencias` (columnas, FK e índices de data-model; completa `ml_conversacion_id` y marca `reemplazada_en` en las filas existentes) en database/migrations/2026_12_15_000001_ampliar_ml_sugerencias.php
- [X] T002 [P] Migración `ml_gestiones` en database/migrations/2026_12_15_000002_create_ml_gestiones_table.php
- [X] T003 [P] Agregar `espera_segundos`, `max_caracteres`, `sugerencia_vencida_segundos`, `ia.tope_usd_por_dia`, `criterio_automatico`, `gestiones` y la clave `gestion` de factura, danado, entrega y embalaje en config/bot_mensajeria.php y .env.example

## Phase 2: Foundational

- [X] T004 Modelo `MercadoLibreGestion`; ampliar `MercadoLibreSugerencia` (casts, scope `vigentes`, relaciones) y `MercadoLibreConversacion` (sugerencias, gestiones, gestionesAbiertas) en app/Models/Integraciones/
- [X] T005 [P] Mudar `ArmadorDeTandas` de app/Services/MercadoLibre/Bot/Laboratorio/ a app/Services/MercadoLibre/Bot/ y ajustar laboratorio y tests/Feature/Bot/ArmadorDeTandasTest.php
- [X] T006 [P] `CatalogoCasos`: validar `gestion` y el largo máximo del texto armado (agregado sin foto y estado de envío más largo), con tests en tests/Feature/Bot/MotorDecisionTest.php
- [X] T007 `ContextoConversacion::envios()`: sumar `estado_ml` y `logistica_ml` crudos, sin quitar nada, en app/Services/MercadoLibre/Mensajeria/ContextoConversacion.php
- [X] T008 Tests de `ContextoReal`: adjunto sacado del texto, previos, foto previa, envío (Flex, Mercado Envíos, otro, mezcla, falla), botiquín (todos, mezcla, sin órdenes), humano reciente sin contar las sugerencias enviadas sin cambios, atendidos, derivada, pedido a mano, en tests/Feature/Bot/ContextoRealTest.php
- [X] T009 `ContextoReal` (última tanda + contexto + estado del envío con una sola consulta) en app/Services/MercadoLibre/Bot/ContextoReal.php

## Phase 3: User Story 1 — Contestar con la sugerencia (P1) 🎯 MVP

**Goal**: la sugerencia aparece sola, la persona la usa y la envía.

**Independent Test**: escenarios 1 a 9 de US1.

- [X] T010 [US1] Tests de `SugeridorMercadoLibre`: estados guardados, `{estado_envio}` completado, entregado/falla/mezcla → persona sin texto, ninguna llave `{` sin completar, reemplazo dentro de la tanda, factura + "gracias" deja vigente la primera, tope diario, error de IA, **ningún POST a Mercado Libre**, nada de textos ni claves en logs, en tests/Feature/Bot/SugeridorMercadoLibreTest.php
- [X] T011 [US1] `SugeridorMercadoLibre` (motor → guardar → completar estado → reemplazar → `touch()`), con el motivo en palabras para la pantalla, en app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php
- [X] T012 [US1] Job `EvaluarTandaMercadoLibre` (demora, comprobación de último mensaje y sin respuesta posterior, bot activo, 1 intento, 90 s, `failed()`) en app/Jobs/EvaluarTandaMercadoLibre.php
- [X] T013 [US1] Webhook: encolar una evaluación por conversación post-venta con mensajes nuevos del comprador, sólo con el bot activo y sin que un error al encolar afecte la recepción, en app/Http/Controllers/Integraciones/MercadoLibreMensajeriaWebhookController.php
- [X] T014 [US1] Tests de webhook y job: ráfaga → una sola decisión, pregunta → ninguna, bot apagado → ninguna, respuesta antes del minuto → ninguna, importador → ninguna, falla de cola → el mensaje se guarda igual, en tests/Feature/Mensajeria/SugerenciasWebhookTest.php
- [X] T015 [US1] `show` devuelve `sugerencias` vigentes; `actualizaciones` deja de devolverlas; `generando` vencida se informa como error, en app/Http/Controllers/Mensajeria/ConversacionController.php
- [X] T016 [US1] `EnvioRespuestaMercadoLibre`: asociar si es de la misma conversación y está vigente, comparar sin espacios de los extremos; actualizar tests/Feature/MercadoLibreEnvioRespuestaTest.php
- [X] T017 [US1] Panel de sugerencias (una o varias; caso, texto o "Lo tiene que ver una persona" + motivo, generando, error) en resources/views/mensajeria/index.blade.php
- [X] T018 [US1] JS: pintar desde `show`, "Usar sugerencia", conservar la sugerencia elegida al repintar la misma conversación, ocultar en preguntas, límite de 350 caracteres en post-venta (también en app/Http/Requests/Mensajeria/EnviarRespuestaMercadoLibreRequest.php, con test), en resources/js/mensajeria.js
- [X] T019 [US1] Pasar `SugerenciaController@store` al job nuevo y recién entonces eliminar `GenerarSugerenciaMercadoLibre`, `GeneradorDeSugerencias`, `GeneradorDeSugerenciasOpenAI`, su binding, `services.openai`, `OPENAI_API_KEY` de .env.example, `openai-php/client` de composer.json y tests/Feature/MercadoLibreSugerenciaTest.php

**Checkpoint**: se puede contestar con sugerencias; todavía no queda nada anotado.

## Phase 4: User Story 2 — Gestiones (P1)

**Goal**: lo que se promete queda anotado y a la vista.

**Independent Test**: escenarios 1 a 6 de US2.

- [X] T020 [US2] Tests de `GestionesMercadoLibre`: se abre en sugerir, "ya atendido" y falta de envío; no con confianza baja ni en casos sin gestión; no duplica; abre otra si la anterior estaba cerrada; resolver, reabrir, rechazo por otra abierta; contestar no la cierra; la venta no cambia, en tests/Feature/Bot/GestionesMercadoLibreTest.php
- [X] T021 [US2] `GestionesMercadoLibre` (abrir o agregar con bloqueo, resolver, reabrir, descartar, gestiones abiertas por venta en una consulta) en app/Services/MercadoLibre/Bot/GestionesMercadoLibre.php y llamarlo desde `SugeridorMercadoLibre`
- [X] T022 [US2] `GestionController@update`, su FormRequest y la ruta `PATCH mensajeria/gestiones/{gestion}` con `permiso:mensajeria.responder`, en app/Http/Controllers/Mensajeria/GestionController.php, app/Http/Requests/Mensajeria/ActualizarGestionRequest.php y routes/web.php
- [X] T023 [US2] `datatable`: `gestiones` por fila y filtro `gestion=1`; `show`: `gestiones`, también con el bot apagado, en app/Http/Controllers/Mensajeria/ConversacionController.php
- [X] T024 [US2] Bandeja: etiquetas en la fila, interruptor "Con gestión pendiente", bloque de gestiones en la conversación con "Marcar resuelta" y "Reabrir" (toast, sin recargar), en resources/views/mensajeria/index.blade.php y resources/js/mensajeria.js
- [X] T025 [US2] Ventas: ícono con tooltip en la columna `id` sin una consulta por fila, y aviso con "Marcar resuelta" en el detalle, en app/Http/Controllers/VentaController.php, resources/views/ventas/detalle.blade.php y resources/js/ventas.js
- [X] T026 [US2] Tests HTTP: permisos, filtro, venta creada después del mensaje, carrito con varias ventas, listado de ventas con cantidad de consultas fija, en tests/Feature/Mensajeria/GestionesTest.php

## Phase 5: User Story 3 — Corregir al bot (P2)

**Independent Test**: escenarios 1 y 2 de US3.

- [X] T027 [US3] `SugerenciaController`: `store` a mano (permiso responder, 422 del contrato, no duplica si hay una generándose) y `descartar` (con su gestión), más rutas, en app/Http/Controllers/Mensajeria/SugerenciaController.php y routes/web.php
- [X] T028 [US3] Botones "No corresponde", "Pedir sugerencia" y "Reintentar" (ocultos sin permiso de responder) en resources/views/mensajeria/index.blade.php y resources/js/mensajeria.js
- [X] T029 [US3] Tests: descartar cierra sólo la gestión que creó; pedir a mano ignora persona reciente, ya atendido y derivada pero no la regla de riesgo; 422 y permisos, en tests/Feature/Mensajeria/SugerenciasManualesTest.php

## Phase 6: User Story 4 — Medir (P2)

**Independent Test**: escenarios 1 y 2 de US4.

- [X] T030 [P] [US4] Tests del informe: cada resultado, exclusión de reemplazadas y pedidas a mano, criterio en el borde (14/15 enviadas, 94/95 %), sin textos por defecto, período vacío, fecha inválida, en tests/Feature/Bot/BotInformeTest.php
- [X] T031 [US4] `InformeSugerencias` y comando `mensajeria:bot-informe` según contracts/informe.md en app/Services/MercadoLibre/Bot/InformeSugerencias.php y app/Console/Commands/BotInforme.php

## Phase 7: User Story 5 — Encender y apagar (P3)

**Independent Test**: escenarios 1 y 2 de US5.

- [X] T032 [US5] Pantalla: interruptor, "el bot no envía nada solo", casos y textos de sólo lectura, sin instrucciones de tono, aviso si falta la clave, en resources/views/configuracion/mercadolibre/bot.blade.php y app/Http/Controllers/Integraciones/MercadoLibreBotConfiguracionController.php
- [X] T033 [US5] Rechazar el encendido sin clave en app/Http/Requests/Mensajeria/GuardarConfiguracionBotMercadoLibreRequest.php y actualizar tests/Feature/MercadoLibreBotConfiguracionTest.php y tests/Feature/Mensajeria/AccesoBandejaTest.php

## Phase 8: Polish

- [X] T034 Correr la suite de Bot, Mensajería y Ventas, y repetir `mensajeria:bot-examen`: ≥ 95 % y 0 graves
- [X] T035 Validar quickstart.md en el navegador contra MySQL local (consola sin errores, sin enviar nada real, sugerencia a la vista en menos de 2 minutos) y borrar los datos de prueba
- [X] T036 Completar docs/documentacion_principal_crm.md §6.5, docs/modelo_datos.md §15 y docs/bot_mensajeria_ml/ con lo realmente implementado, y marcar las tareas

## Dependencies

- Setup → Foundational → US1 → US2 → US3. US4 necesita los datos de US1 y US3. US5 es independiente después de Foundational.
- T009 depende de T005 y T007; T011 de T009; T012 de T011; T013 de T012; T018 de T015 y T017; T019 de T013 (T027 completa después las reglas del pedido a mano).
- T017, T024 y T028 tocan los mismos archivos: en ese orden.

## Parallel Example

```
T002 y T003; después T005 y T006; T030 puede escribirse mientras se hace US5.
```

## Implementation Strategy

US1 y US2 salen **juntas**: sin gestiones, el bot promete cosas que nadie anota. US3 a US5 completan la
versión que se despliega. El despliegue va con el bot apagado; encenderlo es una decisión aparte del usuario.

## Análisis de consistencia (speckit-analyze, 15/12/2026) — fixes aplicados

| ID | Severidad | Hallazgo | Fix |
|---|---|---|---|
| I1 | HIGH | T019 (US1) borraba el job viejo, pero el pedido a mano lo usaba hasta T027 (US3): US1 no cerraba sola | T019 pasa el pedido a mano al job nuevo antes de borrar |
| U1 | HIGH | El cuadro de respuesta deja escribir 2000 caracteres y Mercado Libre acepta 350 en post-venta: una sugerencia alargada se rechazaba al enviar | FR-009, contrato y T018 |
| M1 | MEDIUM | El criterio contaba las "sin usar": contestar desde la app de ML lo haría incumplible sin que el bot se equivoque | Clarifications, FR-023, research R10: se cuentan las enviadas; las no usadas se revisan aparte |
| I2 | MEDIUM | "Vigente" dependía de `modo`, vacío mientras se genera | data-model y R8: la migración marca las filas viejas como reemplazadas |
| I3 | LOW | El plan decía que la bandeja usa `stateSave`; no lo usa | plan corregido |
| I4 | LOW | La spec decía 65 %; el estudio da 62 % (casos superpuestos) | "más del 60 %" |
| C1 | LOW | SC-002 (2 minutos) sin verificación | T035 |

Cobertura: FR-001/003 T012–T014; FR-002 T010; FR-004/005 T008–T009; FR-006 T010–T011; FR-007/008 T015, T017–T018;
FR-009 T018; FR-010 T016; FR-011 T027, T029; FR-012 T014; FR-013 T006; FR-014 T019, T032; FR-015/016 T020–T021;
FR-017 T023–T025; FR-018 T023–T024; FR-019 T020–T022, T024; FR-020 T020; FR-021 T027, T029; FR-022 T001, T011;
FR-023/024 T030–T031; FR-025 T010–T011; FR-026 T013, T023, T032; FR-027 T033; FR-028 T032; FR-029 T013–T014;
FR-030 T010. SC-001 T010; SC-002 T035; SC-003 T018; SC-004 T020; SC-005 T031; SC-006 T010. Sin violaciones de la
constitución. 0 críticos.
