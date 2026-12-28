# Tasks: Reclamos de Mercado Libre

**Input**: `specs/134-reclamos-ml/` (spec, plan, research, data-model, contracts, quickstart)
**Tests**: sí — la spec los pide para la regla, la sincronización, la respuesta y la alerta (plan, Constitution IV).
Todos con `Http::fake` (un solo fake por test con propiedades mutables). Nunca contra Mercado Libre real.

## Phase 1: Setup

- [X] T001 Crear la migración `database/migrations/2026_12_28_000002_reclamos_ml.php` con `ml_reclamos` y `ml_reclamo_mensajes` según data-model.md (`dateTime`, no `timestamp`; índices en `estado`, `espera_a_pompei`, `ml_orden_id`, `ml_conversacion_id`; únicos `ml_claim_id` y `hash`)
- [X] T002 [P] Crear el modelo `app/Models/Integraciones/MercadoLibreReclamo.php` (fillable, casts json/datetime/bool, relaciones `orden`, `conversacion`, `mensajes`; scopes `abiertos`, `esperanAPompei`, `visiblesPorDefecto`, `urgencia`; textos legibles de tipo/etapa/responsable; `puedeResponder()`, `motivoNoResponde()`, `urlMercadoLibre()`)
- [X] T003 [P] Crear el modelo `app/Models/Integraciones/MercadoLibreReclamoMensaje.php` (casts, relación `reclamo`, `enviadoPor`)
- [X] T004 [P] Agregar relaciones inversas: `reclamos()` en `app/Models/Integraciones/MercadoLibreOrden.php` y `reclamoAbierto()` en `app/Models/Integraciones/MercadoLibreConversacion.php`

## Phase 2: Foundational

- [X] T005 Test de la regla en `tests/Feature/Reclamos/EsperaAPompeiTest.php`: le toca (`seller` y `respondent`), acción obligatoria, mediación, cancelaciones nunca, cerrado nunca, le toca al comprador sin obligatoria no; y orden de urgencia (obligatoria por vencimiento → reputación → resto)
- [X] T006 Implementar `app/Services/MercadoLibre/Reclamos/ReglaEsperaAPompei.php` (`espera(array $reclamo, ?array $detalle): bool` y criterio de urgencia usado por el scope `urgencia`) hasta que T005 pase

## Phase 3: User Story 4 — Mantenerlos al día solos (P1)

**Goal**: reclamos traídos y actualizados cada 10 minutos, con carga inicial de 90 días.
**Independent Test**: con respuestas falsas de ML, el comando crea, actualiza, cierra y vincula reclamos; un error de ML no toca nada.

- [X] T007 [US4] Test en `tests/Feature/Reclamos/SincronizarReclamosTest.php`: alta con detalle/reputación/mensajes/devolución; vínculo con orden y conversación por `resource_id`; sin cambios en `last_updated` no pide detalles (salvo los que esperan a Pompei); cierre de uno que ya no figura abierto con su resolución; mensajes sin duplicar por `hash`; `--inicial` pide abiertos + `date_created` de 90 días; ML caído → nada cambia; fechas `-04:00` guardadas en UTC; reclamo sin orden en el CRM queda sin vínculo; reclamo cerrado que vuelve a abrirse (recontacto) vuelve a `opened` y recalcula la alerta; `novedad_en` sólo por reclamo nuevo, mensaje de comprador/mediador o cambio de etapa/responsable
- [X] T008 [US4] Implementar `app/Services/MercadoLibre/Reclamos/SincronizadorReclamos.php` (búsqueda paginada con `players.user_id`+`respondent`, `range` con milisegundos, lectura puntual de los que desaparecen de abiertos, motivo legible guardado una vez, cálculo de `espera_a_pompei` y `novedad_en`, `releer(MercadoLibreReclamo)` para la ficha) hasta que T007 pase
- [X] T009 [US4] Crear el comando `app/Console/Commands/SincronizarReclamosMercadoLibre.php` (`mercadolibre:sincronizar-reclamos {--inicial}`, informa altas/actualizados/cerrados) y programarlo cada 10 minutos con `withoutOverlapping` en `bootstrap/app.php`

## Phase 4: User Story 1 — Alerta en la barra (P1) 🎯 MVP (junto con US4)

**Goal**: ícono propio con la cantidad de reclamos que esperan a Pompei, ordenados por urgencia.
**Independent Test**: con un reclamo que espera a Pompei, `/mensajeria/reclamos/alerta` devuelve 1 y el item; marcar visto no baja la cantidad.

- [X] T010 [US1] Test en `tests/Feature/Reclamos/AlertaReclamosTest.php`: cantidad = esperan a Pompei; orden de urgencia; "nuevo" por usuario y que deja de serlo al marcar visto o abrir la ficha; visto no baja la cantidad; una novedad posterior vuelve a resaltar; los abiertos que ya existían antes de la primera sincronización también cuentan (FR-012); sin `mensajeria.ver` → 403; la limpieza de Monitoreo (`Alertas::limpiarMarcasHuerfanas`) no borra claves `reclamo:`
- [X] T011 [US1] Implementar `app/Services/MercadoLibre/Reclamos/AlertaReclamos.php` (items, claves `reclamo:{id}:{epoch novedad}`, vistos, limpieza de sus propias claves) y excluir el prefijo `reclamo:` en `app/Support/Monitoreo/Alertas.php`
- [X] T012 [US1] Crear `app/Http/Controllers/Mensajeria/ReclamoController.php` con `alerta` y `vistos`, y registrar las rutas de `contracts/endpoints-crm.md` en `routes/web.php` antes de `{conversacion}`
- [X] T013 [US1] Agregar el ícono de reclamos en `resources/views/elements/header.blade.php` (`@can('mensajeria.ver')`, entre la campanita y Monitoreo; panel con lista y "Marcar como vistos") y crear `resources/js/reclamos-topbar.js` (refresco cada 30 s, cuenta regresiva "vence en…", marca de reputación, sin toasts); cargarlo en `resources/views/layouts/default.blade.php` y en `vite.config.js`

## Phase 5: User Story 2 — Ficha y respuesta (P1)

**Goal**: ver el reclamo completo y contestarlo con adjuntos sin salir del CRM.
**Independent Test**: la ficha muestra datos y mensajes; responder con texto y archivo llama a subir adjunto + send-message con el destinatario correcto y queda auditado.

- [X] T014 [P] [US2] Test en `tests/Feature/Reclamos/FichaReclamoTest.php`: datos y textos legibles, mensajes con URL de descarga, `puede_responder` según `available_actions` (comprador/mediador/null con motivo), sólo-ver sin cuadro, relectura si > 2 min, abrir marca vista la novedad, descarga de adjunto inline y 404 para un archivo ajeno, `show` de la conversación devuelve `reclamo_id`
- [X] T015 [P] [US2] Test en `tests/Feature/Reclamos/ResponderReclamoTest.php`: envío al comprador y al mediador; adjuntos subidos antes y nombre normalizado; falla de un adjunto → no se envía nada; texto vacío o > 2000, tipo/tamaño/cantidad de archivos inválidos → 422 sin llamar a ML; las únicas escrituras hacia ML son `attachments` y `send-message` (FR-024); acción ya no habilitada al releer → 422 sin enviar; ML rechaza (400) → mensaje y texto conservado; 403 → "sin permiso para responder reclamos"; modo sólo lectura → no envía; factura de la venta adjuntada; auditoría registrada; sin `mensajeria.responder` → 403; candado contra doble envío
- [X] T016 [US2] Agregar `paraVenta(Venta)` en `app/Services/MercadoLibre/Bot/FacturasDeLaCompra.php` (facturas aprobadas + aviso, misma regla que `paraAdjuntar`)
- [X] T017 [US2] Implementar `app/Services/MercadoLibre/Reclamos/FichaReclamo.php` (JSON de la ficha: textos, mensajes, adjuntos, `puede_responder`, `motivo_no_responde`, factura, venta, conversación, `url_ml`, `releer`)
- [X] T018 [US2] Implementar `app/Services/MercadoLibre/Reclamos/RespuestaReclamo.php` (candado por reclamo, relectura de acciones, subida de adjuntos y factura, `send-message`, relectura posterior, `enviado_por_user_id`; sin `logs_auditoria`, ver data-model) y `app/Http/Requests/Mensajeria/ResponderReclamoRequest.php`
- [X] T019 [US2] Completar `ReclamoController` con `show`, `releer`, `adjunto`, `responder` y `factura` hasta que T014 y T015 pasen; agregar `reclamo_id` al `show` de `app/Http/Controllers/Mensajeria/ConversacionController.php`
- [X] T020 [US2] Crear el componente `resources/js/reclamo-ficha.js` (`window.ReclamoFicha.montar`) y su markup `resources/views/mensajeria/partials/reclamo-ficha.blade.php`: cabecera con textos de ML, motivo, etapa, a quién le toca, vencimiento en hora argentina, reputación; mensajes con adjuntos (PDF/imagen en el modal compartido `AppPdf`); cuadro de respuesta con destinatario visible, adjuntos validados en el navegador, botón de factura, envío AJAX con toast propio; relectura en segundo plano
- [X] T021 [US2] Integrar la ficha en `resources/js/mensajeria.js` y `resources/views/mensajeria/index.blade.php`: con `reclamo_id` se monta la ficha en lugar del aviso de bloqueo; `?reclamo={id}` abre la ficha (o la conversación vinculada) en el panel derecho; registrar el JS en `vite.config.js`

## Phase 6: User Story 3 — Pantalla y venta (P2)

**Goal**: listado con filtros y marca en la venta.
**Independent Test**: el DataTable lista sin cancelaciones por defecto, "Me toca" filtra con la regla, el filtro de tipo muestra cancelaciones; la venta muestra la insignia.

- [X] T022 [P] [US3] Test en `tests/Feature/Reclamos/PantallaReclamosTest.php`: datatable por defecto sin `cancel_purchase`, vistas `me_toca`/`abiertos`/`cerrados`, filtro `tipo[]`, columnas del contrato, permiso; insignia "Reclamo abierto"/"Tuvo reclamo" en `ventas/detalle`
- [X] T023 [US3] Agregar `index` y `datatable` a `ReclamoController` y crear `resources/views/mensajeria/reclamos.blade.php` + `resources/js/reclamos.js` (DataTable server-side, `stateSave`, colvis, colReorder con columna de acciones fija, botones de vista, Select2 de tipo, menú de fila: ficha en modal con `ReclamoFicha`, venta, conversación, Mercado Libre); pagelevel en `config/dz.php`
- [X] T024 [US3] Agregar "Reclamos de Mercado Libre" al desplegable Mensajería en `resources/views/elements/sidebar.blade.php` (con `mensajeria.ver`)
- [X] T025 [US3] Agregar la insignia en `resources/views/ventas/detalle.blade.php` junto a "Origen: Mercado Libre" con enlace a `/mensajeria?reclamo={id}`

## Phase 7: Polish

- [X] T026 Correr `php artisan test tests/Feature/Reclamos tests/Feature/Mensajeria tests/Feature/Bot` y dejar todo en verde
- [X] T027 Validar en navegador local según `quickstart.md` (reclamos sembrados; responder sólo con modo sólo lectura o fakes) y dejar la base local como estaba
- [X] T028 Actualizar `docs/documentacion_principal_crm.md` (spec 134 a "implementada", con lo que haya cambiado) y `docs/modelo_datos.md` si cambió algún campo
- [ ] T029 Deploy (con OK del usuario): backup, `migrate --force`, build, caches, `mercadolibre:sincronizar-reclamos --inicial`, verificación de sólo lectura (quickstart §Producción)

## Dependencies

- Setup (T001–T004) → Foundational (T005–T006) → US4 (T007–T009) → US1 (T010–T013).
- US2 (T014–T021) depende de US4 (necesita reclamos guardados y `releer`); T012 crea el controller que T019 completa.
- US3 (T022–T025) depende de Setup y de `reclamo-ficha.js` (T020) para el modal.
- Polish al final.

## Parallel

- T002, T003, T004 en paralelo. T014, T015 (tests) en paralelo. T022 en paralelo con T020/T021.

## Implementation Strategy

MVP = US4 + US1 (que los reclamos aparezcan solos en la barra): ya cubre la urgencia de no dejar vencer ninguno.
Después US2 (ficha y respuesta) y US3 (pantalla y venta). Se puede deployar el MVP por separado si hace falta.
