# Contrato — Envío masivo de Ventas a ARCA

**Spec**: 109 | **Fase 1**

Dos endpoints. El primero clasifica y congela el conjunto; el segundo procesa una tanda. Ambos bajo
el middleware del listado de Ventas y el permiso `ventas.ver` (research §8).

---

## 0. Ids del filtro — "Seleccionar las N ventas" *(ampliación 2026-12-06)*

```
POST /ventas/arca/masivo/ids
```

Recibe **los mismos parámetros que manda la DataTable del listado** (`columns`, `search`, `order`
y los filtros del panel), form-encoded igual que el pedido propio de la tabla, y los corre por el
mismo pipeline (`VentaController::tablaListado()`) sin paginar. No contacta a ARCA.

```jsonc
{ "ok": true, "ids": [24698, 24733, 24735], "total": 3 }
```

El front **suma** esos ids a la selección. No hay modo "todos del filtro" que se resuelva de nuevo al
enviar.

> Form-encoded y no JSON: Yajra compara `columns[i][searchable]` contra el string `"true"`; en JSON
> llegaría como booleano y el buscador global se ignoraría en silencio.

---

## 1. Previsualización — clasificar la selección

```
POST /ventas/arca/masivo/previsualizar
```

Clasifica la selección en enviables/omitidas y **congela** la lista de IDs a procesar. No contacta a
ARCA.

### Request (JSON)

```jsonc
{ "ids": [1201, 1202, 1205] }   // siempre ids explícitos: la selección del listado
```

Reglas de validación (`EnvioMasivoArcaRequest`):

- `ids` requerido, array de enteros, `min:1`, `max:1000` (`EnvioMasivoArcaRequest::MAXIMO`).
- Sin `exists` por id (serían cientos de consultas): un id inexistente vuelve como omitida.
- *(Eliminado 2026-12-06: `todos_del_filtro` / `filtros` — reemplazados por el endpoint §0.)*

### Response 200

```jsonc
{
  "ok": true,
  "enviables": [
    { "id": 1201, "comprobante": "0001-00000123", "tipo": "B", "fecha": "05/12/2026", "cliente": "Juan Pérez", "total": 15000.0 },
    { "id": 1205, "comprobante": "0001-00000127", "tipo": "A", "fecha": "06/12/2026", "cliente": "ACME SA",    "total": 8200.5 }
  ],
  "omitidas": [
    { "id": 1202, "comprobante": "0001-00000124", "fecha": "05/12/2026", "cliente": "Otro", "total": 900.0, "motivo": "Ya tiene CAE aprobado de ARCA." },
    { "id": 999,  "comprobante": null, "fecha": null, "cliente": "—", "total": null, "motivo": "La Venta ya no existe." }
  ],
  "total_seleccionadas": 4,
  "total_enviables": 2,
  "total_omitidas": 2,
  "importe_total": 23200.5,
  "tamano_tanda": 10
}
```

`enviables` viene **ordenado por fecha de emisión y después por id** (FR-030; antes era sólo por id)
y es la lista definitiva: el front la recorre en tandas y no vuelve a pedir el conjunto (research §2).
`comprobante` es el N° interno de la Venta. Elegibilidad: `EnvioMasivoVentas::enviable()` =
`puedeEnviarseAArca()` **y** sin `legacy_id` **y** sin `sin_comprobante_fiscal` (FR-029).

### Response 422 — no se puede enviar nada

Precondición global incumplida: facturación electrónica desactivada, o sin certificado fiscal.
Se muestra por **toast**, no en modal (convención de spec 040: si no se llegó a contactar a ARCA, va
por toast).

```jsonc
{
  "ok": false,
  "mensaje": "No hay un certificado fiscal configurado — cargalo en Configuración & Ajustes → Facturación Electrónica antes de enviar."
}
```

**Nota**: que ninguna Venta sea enviable **no** es un 422. Es un 200 con `total_enviables: 0` y el
detalle de por qué cada una quedó afuera — el usuario necesita ver los motivos (FR-014).

---

## 2. Tanda — procesar hasta 10 Ventas

```
POST /ventas/arca/masivo/tanda
```

Procesa secuencialmente las Ventas indicadas. **Contacta a ARCA**: cada llamada emite comprobantes
reales e irreversibles.

### Request

```jsonc
{ "ids": [1201, 1205] }
```

`ids`: requerido, array de enteros, `min:1`, `max:10` (`EnvioMasivoVentas::TAMANO_TANDA`).

### Response 200

```jsonc
{
  "ok": true,
  "arca_no_disponible": false,
  "resultados": [
    {
      "id": 1201,
      "estado": "aprobado",
      "cae": "86338366473746",
      "cae_vencimiento": "2026-09-30",
      "numero": "0009-00000123",
      "mensaje": null
    },
    {
      "id": 1205,
      "estado": "rechazado",
      "cae": null,
      "cae_vencimiento": null,
      "numero": null,
      "mensaje": "DocNro 27501362 no se encuentra registrado en los padrones de AFIP"
    }
  ]
}
```

#### Valores de `estado`

| Estado | Significado | Continúa la tanda |
|---|---|---|
| `aprobado` | CAE obtenido. `cae`, `cae_vencimiento` y `numero` presentes. | Sí |
| `rechazado` | ARCA rechazó. `mensaje` trae **el texto tal cual** de ARCA (FR-020). | Sí |
| `omitida` | Dejó de ser enviable entre la previsualización y el envío (FR-027). `mensaje` explica. | Sí |
| `no_enviada` | No se intentó: la tanda se cortó antes por caída de ARCA. | No — corta |

#### Corte por indisponibilidad

Si ARCA deja de responder, la tanda se corta en ese punto: `arca_no_disponible: true`, las Ventas ya
procesadas conservan su resultado y las restantes salen como `no_enviada`. El front detiene el
encadenado y ofrece reintentar (FR-023a).

```jsonc
{
  "ok": true,
  "arca_no_disponible": true,
  "mensaje": "ARCA no está disponible en este momento. Se detuvo el envío.",
  "resultados": [
    { "id": 1201, "estado": "aprobado",   "cae": "86338366473746", "numero": "0009-00000123" },
    { "id": 1205, "estado": "no_enviada", "mensaje": "No se envió: ARCA dejó de responder." }
  ]
}
```

### Garantías del endpoint

1. **Secuencial** (FR-024a): una solicitud a ARCA por vez. Nunca concurrencia.
2. **Reevaluación previa** (FR-027): antes de cada emisión se reconsulta `puedeEnviarseAArca()` sobre
   el modelo fresco. Una Venta que obtuvo CAE mientras el lote corría sale como `omitida`, **no** se
   emite. Esta es la barrera antidoble-emisión: no es opcional.
3. **Aislamiento de fallos** (FR-021): un rechazo individual no interrumpe el resto.
4. **Trazabilidad** (FR-026): cada intento persiste su `ComprobanteFiscal` y su registro en
   `arca_logs_auditoria`, igual que el envío individual. Los rechazos se conservan.
5. **Resultado idéntico al individual** (FR-028): ambos caminos ejecutan `EnvioArcaVenta::enviar()`.

---

## Rutas (routes/web.php)

Dentro del grupo `ventas` existente:

```php
Route::prefix('arca/masivo')->name('arca.masivo.')->group(function () {
    Route::post('previsualizar', [VentaController::class, 'previsualizarEnvioMasivo'])->name('previsualizar');
    Route::post('tanda',         [VentaController::class, 'enviarArcaMasivoTanda'])->name('tanda');
});
```

Nombres resultantes: `ventas.arca.masivo.previsualizar` y `ventas.arca.masivo.tanda`.

**Cuidado con el orden**: deben declararse **antes** de cualquier ruta `ventas/{venta}`, o
`arca` se interpretaría como un parámetro de Venta.

---

## Secuencia completa

```
Usuario selecciona → clic "Enviar a ARCA"
   │
   ├─ POST previsualizar ──→ { enviables: [...], omitidas: [...] }
   │                          Modal de confirmación: "Se enviarán 47, se omiten 3"
   │                          422 → toast, fin
   │
   ├─ Usuario confirma (FR-013)
   │
   ├─ POST tanda (ids 1-10)  ──→ resultados → pintar filas
   ├─ POST tanda (ids 11-20) ──→ resultados → pintar filas
   │   ... hasta agotar, o hasta arca_no_disponible: true
   │
   └─ Resumen final + "Reintentar las no enviadas" si quedaron pendientes
      Al cerrar: tabla.ajax.reload() + KPIs (FR-025)
```
