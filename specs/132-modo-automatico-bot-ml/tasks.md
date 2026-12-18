# Tasks: Bot ML — modo automático general

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md),
[contracts/modo-automatico.md](contracts/modo-automatico.md), [quickstart.md](quickstart.md)

**Tests**: obligatorios (constitución IV: envío público sin intervención humana).

## Phase 1: Setup

- [X] T001 Bloque `'automatico' => ['tope_por_dia' => 100]` en `config/bot_mensajeria.php`
- [X] T002 Migración `database/migrations/2026_12_19_000001_modo_automatico_bot_ml.php` según [data-model.md](data-model.md): `ml_bot_configuracion.automatico` (default false), `ultimo_informe` (json null), `ultimo_informe_en` (dateTime null), borrar `fuera_horario_activa`; `ml_sugerencias.automatica` (string 20 null), `automatica_en` (dateTime null), `automatica_detalle` (string null) e índice `(automatica, automatica_en)`; `down()` reversible (recrea `fuera_horario_activa` en false)

## Phase 2: Foundational

- [X] T003 `app/Models/Integraciones/MercadoLibreBotConfiguracion.php`: fillable/casts nuevos (sin `fuera_horario_activa`), `modo()` (`apagado|sugerencias|automatico`), `automatico()` (= `activo && automatico`) y `cambiarModo(string, User)` que pone `activo`/`automatico` coherentes y registra `actualizada_por`/`actualizada_en`
- [X] T004 [P] `app/Models/Integraciones/MercadoLibreSugerencia.php`: fillable + cast `automatica_en`; constantes `AUTO_PROGRAMADA`, `AUTO_ENVIADA`, `AUTO_NO_HIZO_FALTA`, `AUTO_TOPE`, `AUTO_FALLIDA`
- [X] T005 `app/Services/MercadoLibre/Bot/FueraHorario/RespuestaFueraHorario.php`: la condición de envío pasa a `config->automatico()`; con Sugerencias anota `simulada`; quitar toda referencia a `fuera_horario_activa`. Ajustar `tests/Feature/Bot/FueraHorario/RespuestaFueraHorarioTest.php` (encender = modo Automático) y correrlo

## Phase 3: User Story 2 — Que conteste solo lo que corresponde (P1) 🎯 MVP

**Goal**: con el modo Automático, lo que sale solo se envía una vez, por el circuito normal.

**Independent Test**: pedido de factura y pregunta con respuesta encontrada salen solas una vez cada una.

- [X] T006 [US2] `app/Services/MercadoLibre/Bot/Automatico/RespuestaAutomatica.php`: `saleSola(S)` (D3), `programar(S)` (sólo si `config->automatico()` y `saleSola`; marca `programada` y despacha `EnviarRespuestaAutomatica` con `afterCommit()`), `resolver(S)` con las comprobaciones de research D4 en orden, `marcar()` con `where automatica = 'programada'`, y `lista()` del contrato (desde el catálogo)
- [X] T007 [US2] `app/Jobs/EnviarRespuestaAutomatica.php`: `tries = 1`, timeout 80; carga la sugerencia y llama a `resolver()`; una excepción anota `fallida` con la clase, nunca el texto
- [X] T008 [US2] Llamar a `programar()` en `SugeridorMercadoLibre::guardar` (después del commit, con la sugerencia ya guardada), en `SugeridorMercadoLibre::evaluarPregunta` (junto al `programar` de la 131) y en `app/Services/MercadoLibre/Bot/SugerenciasDeFactura.php` (factura posterior), cada uno en un try que no afecta la sugerencia (log sin textos)
- [X] T009 [US2] Etiqueta "Respuesta automática del bot" en `resources/js/mensajeria.js` (reemplaza la de fuera de horario)
- [X] T010 [P] [US2] `tests/Feature/Bot/Automatico/EnvioAutomaticoTest.php`: factura (texto aprobado, gestión abierta), factura con adjunto, indicaciones de entrega, dañado sin foto (variante que pide foto), pregunta con respuesta encontrada (consulta UNANSWERED y `/answers`), factura aprobada después (spec 127), fuera de horario con modo Automático; en cada uno: un solo envío, `automatica = enviada`, mensaje `automatica = true`, respuesta sin usuario, conversación respondida, sin notificaciones de la campanita; pregunta con respuesta encontrada fuera de horario (sale la respuesta, no el aviso de la 131); el trabajo se despacha sin demora (SC-003); correr el trabajo dos veces envía una sola

## Phase 4: User Story 3 — Que nunca conteste solo lo que no corresponde (P1)

**Goal**: ninguna respuesta automática fuera de "lo que sale solo".

**Independent Test**: cada exclusión con el modo Automático no llama a ML para responder.

- [X] T011 [P] [US3] `tests/Feature/Bot/Automatico/ExclusionesAutomaticoTest.php`: casos sugerencia (¿cuándo llega?, instalación, embalaje), casos persona, caso no reconocido, riesgo, modo Sugerencias y Apagado (sin `programada`), pedida a mano, compra de Pompei, sugerencia anterior a la activación, cambio de modo con el trabajo en cola (`no_hizo_falta`), el comprador escribió otra cosa, una persona contestó, conversación resuelta, sugerencia descartada o reemplazada, factura posterior con las facturas ya enviadas o con un mensaje nuevo del comprador, tope de 100 (`tope`, queda a la vista), pregunta ya respondida en ML (`no_hizo_falta`), consulta a ML que falla (`fallida`, sin enviar), ML rechaza el envío (`fallida`, sin reintento, la sugerencia sigue vigente) y que ningún log lleva texto del comprador (`Log::spy`)
- [X] T012 [US3] Ajustar `RespuestaAutomatica` hasta que pase T011

## Phase 5: User Story 1 — Una sola llave para el bot (P1)

**Goal**: selector de modo con la lista, confirmación y sin interruptores sueltos.

**Independent Test**: cambiar de modo desde la pantalla sin recargar, con la confirmación al elegir Automático.

- [X] T013 [US1] Request de `PUT bot` (`GuardarConfiguracionBotMercadoLibreRequest`): `modo` requerido en `apagado|sugerencias|automatico`; con `sugerencias`/`automatico` exige la clave de la IA (mismo mensaje que hoy); `MercadoLibreBotConfiguracionController::guardar` usa `cambiarModo()` y responde según el contrato; `index` pasa `modo`, `cambiado`, `lista` e `informe`
- [X] T014 [US1] `app/Http/Requests/Mensajeria/GuardarFueraHorarioBotRequest.php` y `guardarFueraHorario` sin `activa` ni `aviso`
- [X] T015 [US1] `resources/views/configuracion/mercadolibre/bot.blade.php`: el switch de encendido pasa a selector de modo (grupo de botones) con la lista de lo que sale solo / sigue siendo sugerencia / siempre una persona y "cambiado por"; modal de Bootstrap de confirmación con la lista y el estado del informe (sin informe, cumple, no cumple con números); tarjeta de fuera de horario sin interruptor y con "Sale sólo con el modo automático"; estilos de modo oscuro para lo nuevo. JS del selector (AJAX, Toastr, errores) en el script de la vista o en `resources/js/configuracion-bot-fuera-horario.js` (sin `activa`)
- [X] T016 [P] [US1] Tests: `tests/Feature/MercadoLibreBotConfiguracionTest.php` (cada modo, 422 por modo inválido y por falta de clave, 403 sin ser admin, `cambiado`, Apagado deja `automatico` en false, la vista trae la lista desde el catálogo y el informe, y una configuración encendida de antes queda en Sugerencias — FR-017) y `tests/Feature/Bot/FueraHorario/ConfiguracionFueraHorarioTest.php` (sin `activa`)

## Phase 6: User Story 4 — Medir lo que salió solo (P2)

- [X] T017 [US4] `app/Services/MercadoLibre/Bot/InformeSugerencias.php`: clave `automaticas` por caso (enviada, no_hizo_falta, tope, fallida, volvieron en 24 h) y `resumenCriterio()` de los casos que salen solos
- [X] T018 [US4] `app/Console/Commands/BotInforme.php`: líneas de automáticas; al correr completo guarda `ultimo_informe`/`ultimo_informe_en` y lo informa; `bootstrap/app.php`: `mensajeria:bot-informe` diario 6:30 con `withoutOverlapping`
- [X] T019 [P] [US4] Casos en `tests/Feature/Bot/BotInformeTest.php`: línea por caso con cada resultado y `volvieron`; guarda el resumen al correr completo y no con `--caso` ni `--sin-ia`

## Phase 7: Polish

- [X] T020 `php artisan test tests/Feature/Bot tests/Feature/Mensajeria tests/Feature/Agenda tests/Feature/MercadoLibreBotConfiguracionTest.php` en verde
- [X] T021 Navegador local según [quickstart.md](quickstart.md): escritorio, celular, modo oscuro, sin errores de consola; dejar el modo como estaba
- [X] T022 Pasar las entradas de la spec 132 en `docs/documentacion_principal_crm.md` y `docs/modelo_datos.md` §15 a implementada, con las decisiones que surjan
- [X] T023 Reporte al usuario: al desplegar queda en Sugerencias; activar Automático en producción requiere su OK

## Dependencies

- T001–T002 → T003–T005 → US2 (T006–T010) → US3 (T011–T012) → US1 (T013–T016) → US4 (T017–T019) → Polish.
- US1 va después de US2/US3 para que el selector active algo que ya existe y está probado.
- [P]: T004 con T003; T010, T011, T016 y T019 son archivos de test propios.

## Implementation Strategy

MVP = Phases 1–4 (el envío y sus exclusiones, probados por tests con el modo puesto a mano). Después la pantalla
(US1) y el informe (US4). Nada se activa en producción sin OK del usuario.

## Notas de implementación (18/12/2026)

- Suite del bot, mensajería y configuración en verde; 20 tests nuevos en `tests/Feature/Bot/Automatico/`.
- Mandar la factura adjunta cierra la gestión "factura" (comportamiento de la spec 127); `GestionesMercadoLibre::facturaEnviada` acepta usuario nulo. FR-014 se ajustó.
- El JS del selector de modo quedó inline en `bot.blade.php` (es chico y sólo vive en esa pantalla).
- Revisión en navegador local: selector, modal sin informe, confirmar → Toastr, volver a Sugerencias/Apagado sin modal, tarjeta 131 sin interruptor; escritorio, 390x844 y modo oscuro; consola sin errores. Modo local dejado en Apagado.
