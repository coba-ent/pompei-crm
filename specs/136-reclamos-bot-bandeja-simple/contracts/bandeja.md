# Contrato: bandeja por pestañas

## GET /mensajeria/datatable  (permiso mensajeria.ver)

Parámetros: DataTables estándar + `pestana` = `preguntas|post_venta` (sin valor o inválido → la elegida por el
servidor: la primera con algo para responder en orden reclamos → post_venta → preguntas; si es `reclamos`, la
respuesta trae `pestana_elegida: "reclamos"` y `data: []`, y el front cambia la fuente). `search[value]` = buscador
(spec 129, dentro de la pestaña). Se ignoran `estado`, `tipo` y `gestion` (ya no existen).

Respuesta (además de lo de DataTables):

```json
{
  "pestana": "post_venta",
  "pestana_elegida": "post_venta",
  "contadores": {"preguntas": 2, "post_venta": 1, "reclamos": 1},
  "data": [{
    "id": 181, "tipo": "post_venta", "comprador": "…", "ultimo_mensaje": "…", "fecha": "…",
    "estado_bandeja": {"clave": "para_responder", "etiqueta": "Para responder", "motivo": "Lo ve una persona: cambio de modelo"},
    "gestiones": [{"tipo": "cambio", "etiqueta": "Cambio pendiente"}],
    "bloqueo": null, "nueva": true
  }]
}
```

Orden fijo: `para_responder` primero, luego `ultimo_mensaje_en DESC`. Post-venta incluye las compras.

## GET /mensajeria/reclamos/bandeja  (permiso mensajeria.ver)

DataTables (server-side) de `ml_reclamos` visibles por defecto (sin cancelaciones), abiertos + cerrados con
`cerrado_en >= now-90d`. Búsqueda: apodo/nombre del comprador, número de reclamo, número de venta, título del producto.
Misma forma de fila: `{id, comprador, titulo (producto), motivo, fecha, estado_bandeja{clave, etiqueta, motivo},
vence_en, reputacion, primer_contacto}` + `contadores`.

Claves de estado de reclamo: `para_responder` (motivo: "Vence en 5 h", "Revisá la devolución", "Te toca responder"),
`espera_comprador`, `mediacion`, `cerrado` (etiqueta "Cerrado · a favor del comprador/de Pompei").

## GET /mensajeria/{id}  (existente) — agrega

`estado_bandeja` (como arriba) y `zona` `{clave: flex|mercado_envios|desconocida, texto: "Córdoba · Mercado Envíos"}`.

## Contadores

- preguntas / post_venta: conversaciones del tipo con `para_responder`.
- reclamos: `MercadoLibreReclamo::visiblesPorDefecto()->esperanAPompei()->count()`.
