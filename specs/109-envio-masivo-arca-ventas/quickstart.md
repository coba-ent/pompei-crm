# Quickstart — Validación del envío masivo a ARCA (spec 109)

**Fase 1** | **Fecha**: 2026-09-20

Guía para validar la feature de punta a punta. Cubre tests automatizados y verificación manual.

> ⚠️ **NUNCA validar contra ARCA producción.** El proyecto tiene una regla establecida: las pruebas
> funcionales van en local, y la validación post-deploy en el VPS es **sólo de lectura**. Un envío
> masivo de prueba contra producción emite comprobantes reales ante el fisco — el incidente del
> 04/08/2026 fue exactamente eso, con **una** venta.

---

## Prerrequisitos

```bash
# Dependencias y assets
composer install
npm install && npm run build      # o `npm run dev` mientras se itera

# Base local (XAMPP, MySQL root sin password, DB `contagram`)
php artisan migrate               # no hay migraciones nuevas en esta spec
php artisan serve
```

Para las pruebas manuales hacen falta:
- Función avanzada **Facturación Electrónica** activa.
- Certificado fiscal de **homologación** cargado (Configuración & Ajustes → Facturación Electrónica).
- Varias Ventas con `tipo_comprobante` A/B/C sin CAE, y al menos una ya facturada y una no fiscal
  (para ver la clasificación de omitidas).

---

## Tests automatizados

```bash
php artisan test --filter=EnvioMasivoArca
```

### `tests/Feature/EnvioMasivoArcaTest.php`

| Escenario | Qué prueba | FR |
|---|---|---|
| Previsualización clasifica correctamente | Mezcla de enviables / ya facturada / no fiscal → cada una en su grupo con motivo | FR-011, FR-012 |
| Previsualización con `todos_del_filtro` | El conjunto resuelto coincide con el de la tabla bajo el mismo filtro | FR-004 |
| Sin certificado fiscal → 422 | No se contacta a ARCA | FR-015 |
| Ninguna enviable → 200 con `total_enviables: 0` | No es 422; trae los motivos | FR-014 |
| La tanda rechaza más de 10 ids | 422 por validación | FR-024b |
| Un rechazo no corta la tanda | 3 ids, el del medio rechazado → los 3 traen resultado | FR-021 |
| `ArcaNoDisponibleException` corta | `arca_no_disponible: true`, restantes como `no_enviada` | FR-023 |
| El rechazo se propaga textual | El `mensaje` es idéntico al de ARCA, sin reformular | FR-020 |
| Sin permiso `ventas.ver` → 403 | En ambos endpoints | FR-010 |
| Cada intento persiste su comprobante | Aprobados y rechazados quedan registrados | FR-026 |

### `tests/Feature/EnvioMasivoArcaNoDuplicaTest.php`

**El test más importante de la feature.** Cubre la barrera antidoble-emisión:

| Escenario | Qué prueba | FR |
|---|---|---|
| Venta que obtiene CAE entre previsualización y tanda | Sale `omitida`, **no** se emite; `EmisorComprobante` no se invoca para ella | FR-027 |
| Venta con rechazo previo | Sí es enviable (un rechazo no bloquea el reintento) | US3.4 |
| Venta con rechazo **y** aprobación (caso Venta 24447) | Se considera facturada → `omitida`. Este es el caso que el `morphOne` mal ordenado rompía | FR-027 |
| Reintento tras fallo parcial | Sólo procesa las no aprobadas; las que obtuvieron CAE quedan excluidas | FR-023b |
| Envío secuencial | `EmisorComprobante` se invoca una vez por Venta, en orden, nunca en paralelo | FR-024a |

Los tests **mockean** `EmisorComprobante` / `EnvioArcaVenta`: no se contacta ARCA, ni siquiera
homologación. Lo que se verifica es la orquestación, que es donde vive el riesgo de esta spec.

### Regresión obligatoria

```bash
php artisan test --filter=EnvioManualArca     # tests de spec 040
```

Deben pasar **sin modificarse**. La extracción de `EnvioArcaVenta` (research §1) es mecánica: si
algún test de 040 necesita cambiar, la extracción alteró el comportamiento y hay que revisarla antes
de seguir.

---

## Validación manual (local, homologación)

### Flujo 1 — Selección múltiple (US1, sin tocar ARCA)

1. Abrir **Ingresos → Ventas**.
2. Tildar una fila → aparece la barra con "1 venta seleccionada".
3. Tildar la cabecera → se marcan las 10 de la página.
4. Con un filtro que devuelva más que una página, usar "Seleccionar las N ventas" → el contador pasa
   a N y el link desaparece.
5. Destildar una fila → vuelve a contar sólo las marcadas.
6. Cambiar de página / aplicar filtro / reordenar → **la selección se limpia** (FR-005).
7. Botón de cerrar → se destilda todo.

### Flujo 2 — Clasificación previa (US3)

1. Seleccionar deliberadamente una mezcla: 3 facturables, 1 ya con CAE, 1 no fiscal (X/presupuesto).
2. Clic en **Enviar a ARCA** → el modal de confirmación debe decir que se enviarán **3** y se omiten
   **2**, con el motivo de cada omitida.
3. Verificar que la advertencia de irreversibilidad esté visible **antes** del botón de confirmar.
4. Cancelar → no se envió nada; la selección se mantiene.

### Flujo 3 — Envío y resultado (US2)

1. Con 3 Ventas facturables seleccionadas, confirmar.
2. Observar: barra de progreso, filas que pasan de pendiente a su desenlace.
3. Las aprobadas muestran número de comprobante y CAE; las rechazadas, el texto de ARCA.
4. Al terminar: resumen con totales. El modal **no se cierra solo** (FR-022).
5. Cerrar → la tabla y los KPIs se actualizan **sin recargar la página** (FR-025).
6. Verificar en la fila que las aprobadas ya no ofrecen "Enviar a ARCA".

### Flujo 4 — Caída de ARCA y reintento

Simulable apagando la conectividad o apuntando a un endpoint inválido a mitad del lote:

1. El proceso se detiene; lo emitido conserva su resultado.
2. Se informa que el resto no se envió por indisponibilidad.
3. Aparece **"Reintentar las no enviadas"**.
4. Restaurar conectividad y reintentar → procesa **sólo** las pendientes; las ya emitidas no se
   vuelven a enviar.

### Flujo 5 — Doble disparo (FR-024)

1. Con un lote en curso, intentar disparar la acción de nuevo (doble clic, o el botón del listado).
2. No debe iniciarse un segundo envío.

---

## Verificación en base de datos

Tras un lote de prueba, confirmar que **no hay doble emisión**:

```sql
-- Ninguna Venta debe tener más de un comprobante APROBADO.
-- Si esta consulta devuelve filas, hay doble emisión ante el fisco: es un bug bloqueante.
SELECT comprobantable_id, COUNT(*) AS aprobados
FROM comprobantes_fiscales
WHERE comprobantable_type LIKE '%Venta'
  AND estado = 'aprobado'
GROUP BY comprobantable_id
HAVING COUNT(*) > 1;
```

> Ojo con `comprobantable_type`: en MySQL el valor lleva barras invertidas (`App\Models\Venta`). Por
> eso el `LIKE '%Venta'` en lugar de una igualdad — es un gotcha ya conocido del proyecto.

Y que los rechazos se conservaron:

```sql
SELECT estado, COUNT(*) FROM comprobantes_fiscales
WHERE comprobantable_type LIKE '%Venta' GROUP BY estado;
```

---

## Criterios de aceptación de la validación

- [ ] `php artisan test --filter=EnvioMasivoArca` en verde
- [ ] Los tests de spec 040 pasan **sin haber sido modificados**
- [ ] La consulta de doble emisión devuelve **0 filas**
- [ ] Los 5 flujos manuales se comportan como se describe
- [ ] Ninguna operación recarga la página
- [ ] Un rechazo de ARCA se lee textual en el modal, sin reformular
