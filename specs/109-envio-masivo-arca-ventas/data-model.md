# Data Model — Envío masivo de Ventas a ARCA (spec 109)

**Fase 1** | **Fecha**: 2026-09-20

## Resumen: sin cambios de esquema

**Esta feature no agrega ni modifica tablas, columnas, índices ni relaciones.** No hay migraciones.
`docs/modelo_datos.md` no se toca.

Es consecuencia directa de la decisión Q4 de `/speckit-clarify`: el lote de envío **no se persiste**.
Vive en la memoria del navegador mientras el modal está abierto y desaparece al cerrarlo. La
evidencia durable de lo ocurrido son los registros que el envío individual ya produce.

---

## Entidades existentes involucradas

### `ventas`

Sólo lectura para decidir elegibilidad. La feature no escribe en esta tabla; las escrituras las hace
`EmisorComprobante` sobre `comprobantes_fiscales`.

Campos consultados:

| Campo | Uso |
|---|---|
| `id` | Identificación en la selección y en el modal |
| `tipo_comprobante` | Elegibilidad: sólo `A`/`B`/`C` son fiscales |
| `cliente_id` | Mostrar el cliente en el modal; datos fiscales del receptor |
| `fecha_emision`, `subtotal_con_descuento`, `total` | Payload fiscal |

### `comprobantes_fiscales`

**Es la fuente de verdad de la elegibilidad y la evidencia del resultado.** Escrita por
`EmisorComprobante` (un registro por intento, ya sea aprobado o rechazado).

> **Regla crítica heredada (14/08/2026, Venta 24447)**: una Venta puede tener **varios** comprobantes
> fiscales. Los rechazos se conservan; un reintento exitoso **agrega** un registro aprobado sin
> reemplazar al rechazado. Por eso `Venta::comprobanteFiscal()` es un `morphOne` con orden explícito
> (`CASE WHEN estado = 'aprobado' THEN 0 ELSE 1 END`, luego `id DESC`) que devuelve el **vigente**.
>
> **Consecuencia para esta feature**: la elegibilidad se consulta **siempre** vía
> `Venta::puedeEnviarseAArca()`, nunca con un `whereHas` ad-hoc sobre `comprobantes_fiscales`. Una
> consulta propia que olvide ese orden reintroduce el bug que permitía emitir dos veces ante el
> fisco — multiplicado por el tamaño del lote.

### `arca_logs_auditoria`

Escrita por la integración existente. La feature no la toca directamente: hereda la trazabilidad por
usar el mismo camino de emisión (FR-026).

---

## Estructuras en memoria (no persistidas)

### Lote (cliente — `ventas.js`)

Estado del modal mientras dura la operación:

```js
{
  pendientes: [1201, 1205, ...],   // ids que faltan procesar, congelados en la previsualización
  resultados: Map<id, {            // desenlace por Venta, se pinta en el modal
    estado, cae, cae_vencimiento, numero, mensaje
  }>,
  omitidas: [{ id, cliente, motivo }],
  enCurso: false,                  // guarda contra doble disparo (FR-024)
  arcaNoDisponible: false,
}
```

Se descarta al cerrar el modal. Si el usuario cierra el navegador, las tandas restantes no se envían
— comportamiento deseado (research §3).

### `ResultadoEnvio` (servidor — value object)

Devuelto por `EnvioArcaVenta::enviar()` y serializado por el controlador. Sin tabla asociada:

| Campo | Tipo | Notas |
|---|---|---|
| `id` | int | Id de la Venta |
| `estado` | string | `aprobado` / `rechazado` / `omitida` / `no_enviada` |
| `cae` | ?string | Sólo si `aprobado` |
| `cae_vencimiento` | ?string | Sólo si `aprobado` |
| `numero` | ?string | Número de comprobante asignado por ARCA |
| `mensaje` | ?string | Texto **literal** del rechazo de ARCA (FR-020), o motivo de omisión |

---

## Reglas de elegibilidad (sin cambios)

Idénticas al envío individual — `Venta::puedeEnviarseAArca()`:

1. `tipo_comprobante` ∈ {`A`, `B`, `C`} — los no fiscales quedan fuera.
2. Función avanzada `facturacion_electronica` activa.
3. La Venta **no** tiene un `ComprobanteFiscal` con `estado = 'aprobado'`.

Más la precondición global `CertificadoFiscal::activo()`, que se evalúa una sola vez en la
previsualización (si falla, no se envía nada).

Un rechazo previo **no** bloquea el reintento: la Venta sigue siendo enviable (FR + spec §US3.4).

---

## Deuda técnica declarada

Ninguna a nivel de datos. La única deuda de la feature es de front (research §7): si aparece un
tercer listado con selección múltiple, extraer `resources/js/seleccion-tabla.js`.
