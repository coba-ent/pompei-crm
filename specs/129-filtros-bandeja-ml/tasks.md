# Tasks: Filtros de la bandeja de Mercado Libre

**Input**: spec.md, plan.md, research.md, contracts/listado.md

## Phase 1: Foundational

- [X] T001 Tests del listado (estado, tipo, gestión, combinación, valor desconocido, `pendientes`, `recordsTotal`) en tests/Feature/Mensajeria/FiltrosBandejaTest.php (FR-001, FR-003, FR-004)
- [X] T002 `FiltrosBandeja` con estado, tipo y gestión en app/Services/MercadoLibre/Mensajeria/FiltrosBandeja.php, usada por app/Http/Controllers/Mensajeria/ConversacionController.php

## Phase 2: US1 — Pendientes (P1)

- [X] T003 [US1] Test y orden por espera en tests/Feature/Mensajeria/FiltrosBandejaTest.php y app/Services/MercadoLibre/Mensajeria/FiltrosBandeja.php (FR-002)
- [X] T004 [US1] Botones de estado con número en resources/views/mensajeria/index.blade.php y resources/js/mensajeria.js (FR-001, FR-008, FR-009)

## Phase 3: US2 — Buscador (P1)

- [X] T005 [US2] Tests y búsqueda ampliada (orden, carrito, producto, texto, varias palabras, números cortos) en los mismos archivos que T003 (FR-005, FR-006)
- [X] T006 [US2] Texto de ayuda del buscador en resources/views/mensajeria/index.blade.php

## Phase 4: US3 — Tipo y gestión (P2)

- [X] T007 [US3] Menú Filtros con contador, Limpiar y aviso de lista vacía en resources/views/mensajeria/index.blade.php y resources/js/mensajeria.js (FR-003, FR-007)

## Phase 5: Cierre

- [X] T008 Navegador contra MySQL y medición con 2.000 conversaciones, según quickstart.md (SC-001 a SC-003)
- [X] T009 docs/documentacion_principal_crm.md y suites de Mensajería y Bot
