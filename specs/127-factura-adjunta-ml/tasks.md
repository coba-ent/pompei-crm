# Tasks: Bot ML — factura adjunta en la sugerencia

**Input**: spec.md, plan.md, research.md, data-model.md, contracts/

**Tests**: incluidos (documentos fiscales a terceros; plan, principio IV).

## Phase 1: Setup

- [ ] T001 Migración: `origen` y `adjuntos` en `ml_sugerencias`; `posterior` y `adjuntos` en `ml_respuestas_enviadas`; `adjuntos` en `ml_mensajes`; rehacer `ml_mensaje_id_si_exito` y su índice único, con `down()`; probarla en MySQL y SQLite, en database/migrations/2026_12_15_000003_factura_adjunta_en_mensajeria_ml.php
- [ ] T002 [P] Variantes `con_factura` y `con_facturas` y palabras de corrección en config/bot_mensajeria.php

## Phase 2: Foundational

- [ ] T003 `origen`, `adjuntos`, `posterior`: fillable, casts y `scopeVigentes` por origen (data-model) en app/Models/Integraciones/MercadoLibreSugerencia.php y app/Models/Integraciones/MercadoLibreRespuestaEnviada.php
- [ ] T004 [P] Tests de `subirArchivo`: multipart con nombre y contenido, token, modo sólo lectura, 401 con renovación, 5xx con reintento, y que el historial no guarde el contenido, en tests/Feature/Mensajeria/SubirArchivoTest.php
- [ ] T005 `ClienteMercadoLibre::subirArchivo()` sobre el mismo circuito de reintentos e historial, sin cambiar las llamadas actuales, en app/Services/MercadoLibre/ClienteMercadoLibre.php
- [ ] T006 [P] `GeneradorPdf::factura()`: mismo documento, nombre `Factura-{letra}-{número}.pdf`, en app/Services/Documentos/GeneradorPdf.php
- [ ] T007 Tests de `FacturasDeLaCompra`: B y A aprobadas; sin venta; sin factura; rechazada + aprobada; varias ventas completas e incompletas; nota de crédito; letra distinta en los dos sentidos; tabla de frases con "factura a nombre/a mi/a la" y "factura A a nombre de"; CUIT igual, distinto, que contiene el DNI, e inválido (número de orden); vale lo último; "está mal" sólo en la última tanda y no contra una factura aprobada después, en tests/Feature/Bot/FacturasDeLaCompraTest.php
- [ ] T008 `FacturasDeLaCompra` y `ResultadoFacturas` (facturas o motivo con su texto) en app/Services/MercadoLibre/Bot/

**Checkpoint**: se sabe qué factura corresponde; nada cambió todavía en la pantalla.

## Phase 3: User Story 1 — Contestar con la factura (P1) 🎯 MVP

**Goal**: la sugerencia trae la factura y se envía en un mensaje.

**Independent Test**: escenarios 1 a 5 de US1.

- [ ] T009 [US1] Tests del sugeridor: con factura → texto y adjuntos; varias → plural; sin factura → texto actual y aviso; otros casos sin cambios; "ya atendido" con factura sin enviar → la sugiere, ya enviada → no (FR-019); ningún POST a Mercado Libre, en tests/Feature/Bot/SugeridorMercadoLibreTest.php
- [ ] T010 [US1] Enganchar `FacturasDeLaCompra` en el caso `factura`, dejando al motor sin cambios, en app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php
- [ ] T011 [US1] Tests de envío con `Http::fake`: orden subir → enviar; `attachments` en las dos rutas (estándar y agente) y ausente sin factura; falla la subida → ningún mensaje y sin registro de éxito; falla el mensaje → reintentable; los rechazos del contrato; candado tomado → 409; gestión resuelta por quien envía; factura quitada → gestión abierta y "con cambios"; auditoría de adjuntos, en tests/Feature/Mensajeria/EnvioConFacturaTest.php
- [ ] T012 [US1] Envío con factura: candado por conversación, revalidar, generar, subir, enviar, registrar con `LEYENDA_ADJUNTO` y cerrar la gestión, en app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php, app/Services/MercadoLibre/Bot/GestionesMercadoLibre.php, app/Http/Requests/Mensajeria/EnviarRespuestaMercadoLibreRequest.php y app/Http/Controllers/Mensajeria/ConversacionController.php
- [ ] T013 [US1] Sacar la leyenda antes de comparar en `humanoReciente` (research R8), con test en tests/Feature/Bot/ContextoRealTest.php, en app/Services/MercadoLibre/Bot/ContextoReal.php
- [ ] T014 [US1] Ver la factura: ruta, permiso `mensajeria.ver`, 404 si no es de esa sugerencia; `paraPantalla()` con `origen`, `aviso` y `adjuntos` revalidados; tests en tests/Feature/Mensajeria/FacturaDeSugerenciaTest.php; en routes/web.php, app/Http/Controllers/Mensajeria/SugerenciaController.php y app/Models/Integraciones/MercadoLibreSugerencia.php
- [ ] T015 [US1] Pantalla: factura en la sugerencia (abre en `AppPdf`), en el cuadro de respuesta con botón para quitarla, aviso cuando no se adjunta, borrador por conversación con factura, "Enviando…" mientras sube, en resources/views/mensajeria/index.blade.php y resources/js/mensajeria.js

**Checkpoint**: se contesta con la factura cuando ya está hecha.

## Phase 4: User Story 3 — Nunca una equivocada (P1)

**Goal**: con cualquier duda, no se adjunta y se explica.

**Independent Test**: escenarios 1 a 6 de US3.

- [ ] T016 [US3] "Está mal" → a una persona, sin texto y con gestión; motivos a la vista; con tests en tests/Feature/Bot/SugeridorMercadoLibreTest.php, en app/Services/MercadoLibre/Bot/SugeridorMercadoLibre.php
- [ ] T017 [US3] Test de punta a punta: nota de crédito hecha entre sugerir y enviar → 422 y ninguna llamada a Mercado Libre; `adjuntar_factura` con la sugerencia de otra conversación → 422, en tests/Feature/Mensajeria/EnvioConFacturaTest.php

## Phase 5: User Story 2 — Mandarla cuando esté lista (P1)

**Goal**: la factura aprobada después aparece sola para enviar.

**Independent Test**: escenarios 1 a 5 de US2.

- [ ] T018 [US2] Tests de posteriores: aparece; no se duplica al correr dos veces; reemplaza la de 48 h sin usar y nace con `origen = mensaje`; no aparece con gestión cerrada, adjunto posterior del negocio, descartada o enviada antes; desaparece al cerrar la gestión; bot apagado → nada; sin llamadas a ML ni a la IA; una gestión con error no frena a las demás, en tests/Feature/Bot/SugerenciasDeFacturaTest.php
- [ ] T019 [US2] `SugerenciasDeFactura` y comando `mensajeria:bot-facturas`, cada 5 minutos sin superposición, en app/Services/MercadoLibre/Bot/SugerenciasDeFactura.php, app/Console/Commands/BotFacturas.php y bootstrap/app.php
- [ ] T020 [US2] Enviar una posterior en conversación respondida; rechazar cualquier otro segundo mensaje y la posterior sin factura; descartarla cierra la gestión de factura; con tests en tests/Feature/Mensajeria/EnvioConFacturaTest.php y tests/Feature/Mensajeria/SugerenciasManualesTest.php; en app/Services/MercadoLibre/Mensajeria/EnvioRespuestaMercadoLibre.php y app/Services/MercadoLibre/Bot/GestionesMercadoLibre.php
- [ ] T021 [US2] Motivo en la gestión de factura abierta (FR-024), calculado al abrir la conversación y sólo para las abiertas, con tests en tests/Feature/Mensajeria/GestionesTest.php, en app/Http/Controllers/Mensajeria/ConversacionController.php y resources/js/mensajeria.js
- [ ] T022 [US2] Pantalla: título "La factura ya está lista", habilitar el cuadro de respuesta al usarla aunque la conversación esté respondida, y resaltar la fila en la bandeja, en resources/js/mensajeria.js y app/Http/Controllers/Mensajeria/ConversacionController.php

**Checkpoint**: lo prometido se cumple sin que nadie tenga que acordarse.

## Phase 6: User Story 4 — Fotos y archivos en el chat (P2)

**Goal**: los adjuntos se ven sin ir a Mercado Libre.

**Independent Test**: escenarios 1 a 6 de US4.

- [ ] T027 [US4] Tests: guarda los adjuntos (los dos formatos de ML); reimportar los completa sin duplicar; archivo inline o descarga según el tipo; índice inexistente, peligroso, sin permiso y falla de Mercado Libre; el que se envía con la factura queda guardado, en tests/Feature/Mensajeria/AdjuntosTest.php
- [ ] T028 [US4] Guardar y completar `adjuntos` en app/Services/MercadoLibre/Mensajeria/RecepcionMensajeMercadoLibre.php y app/Models/Integraciones/MercadoLibreMensaje.php
- [ ] T029 [US4] `ClienteMercadoLibre::descargarArchivo()`, `AdjuntoController` y ruta, en app/Services/MercadoLibre/ClienteMercadoLibre.php, app/Http/Controllers/Mensajeria/AdjuntoController.php y routes/web.php
- [ ] T030 [US4] Pantalla: miniatura ampliable, PDF en el visor, descarga y aviso si falla, en resources/js/mensajeria.js y resources/views/mensajeria/index.blade.php

## Phase 7: Polish

- [ ] T023 [P] Informe: separar con y sin factura, posteriores aparte y fuera del criterio, con tests en tests/Feature/Bot/BotInformeTest.php, en app/Services/MercadoLibre/Bot/InformeSugerencias.php y app/Console/Commands/BotInforme.php
- [ ] T024 Nombrar las variantes nuevas ("Si la factura ya está hecha", "Si son varias facturas") en la lista de casos de resources/views/configuracion/mercadolibre/bot.blade.php
- [ ] T025 Correr el quickstart completo en local (MySQL y navegador, sin enviar) y el examen del laboratorio; borrar los datos de prueba
- [ ] T026 Pasar a "implementada" en docs/documentacion_principal_crm.md §6.5, docs/modelo_datos.md §15 y docs/bot_mensajeria_ml/

## Dependencies

- T001 → T003 → todo. T005, T006 y T008 → T012. T008 → T010 → T016.
- US1 → US3 y US2 (usan el mismo envío). T012 → T020. T015 → T022.
- T002, T004, T006 y T023 se pueden hacer en paralelo con lo que no comparte archivos.

## Implementation Strategy

Fases 1 a 4 juntas son el mínimo publicable: factura adjunta **con** las reglas de "no equivocarse". US2 se suma
después y se publica todo junto.
