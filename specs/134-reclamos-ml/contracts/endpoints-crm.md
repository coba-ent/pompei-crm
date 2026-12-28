# Contrato — endpoints del CRM (spec 134)

Todos bajo `Route::prefix('mensajeria')->name('mensajeria.')`, **declarados antes** de `{conversacion}` para que
`reclamos` no se tome como id. Lectura con `permiso:mensajeria.ver`; envío con `permiso:mensajeria.responder`.
Respuestas JSON; errores de validación 422 con `message` (toast) y `errors`.

| Método | Ruta | Nombre | Permiso | Qué hace |
|---|---|---|---|---|
| GET | `/mensajeria/reclamos` | `mensajeria.reclamos.index` | ver | Pantalla Reclamos (Blade + DataTable) |
| GET | `/mensajeria/reclamos/datatable` | `mensajeria.reclamos.datatable` | ver | Server-side. Filtros: `vista` (`me_toca`, `abiertos`, `cerrados`, `todos`; default `todos` sin `cancel_purchase`), `tipo[]` |
| GET | `/mensajeria/reclamos/alerta` | `mensajeria.reclamos.alerta` | ver | Barra superior: `{cantidad, nuevos, items:[{id, clave, nuevo, comprador, producto, motivo, etapa, vence_en, obligatoria, reputacion, url}]}` ordenados por urgencia |
| POST | `/mensajeria/reclamos/alerta/vistos` | `mensajeria.reclamos.alerta.vistos` | ver | `{claves:[…]}` → marca vistas; no cambia `cantidad` |
| GET | `/mensajeria/reclamos/{reclamo}` | `mensajeria.reclamos.show` | ver | Ficha: datos del reclamo, mensajes (con URL de descarga por adjunto), `puede_responder` (`complainant`/`mediator`/null), `motivo_no_responde`, `factura` (facturas adjuntables + aviso), `venta`, `conversacion_id`, `url_ml`, `releer` (bool: si la lectura tiene > 2 min). Abrir la ficha marca vista su novedad |
| POST | `/mensajeria/reclamos/{reclamo}/releer` | `mensajeria.reclamos.releer` | ver | Relee de ML (si > 2 min) y devuelve la ficha actualizada |
| GET | `/mensajeria/reclamos/{reclamo}/adjuntos/{archivo}` | `mensajeria.reclamos.adjunto` | ver | Baja de ML y sirve inline (`Content-Disposition: inline`). `archivo` debe estar en algún mensaje del reclamo (si no, 404) |
| POST | `/mensajeria/reclamos/{reclamo}/responder` | `mensajeria.reclamos.responder` | responder | multipart: `texto` (requerido, ≤ 2000), `archivos[]` (opc., jpg/jpeg/png/pdf, ≤ 5 MB c/u, máx. 5), `adjuntar_factura` (bool). 200 `{ok, ficha}`; 422 `{message}` si ML ya no habilita, si falló un adjunto, si está en modo sólo lectura o si ML rechazó |
| GET | `/mensajeria/reclamos/{reclamo}/factura/{comprobante}` | `mensajeria.reclamos.factura` | ver | Vista previa del PDF de la factura que se adjuntaría (modal PDF compartido) |

## Cambios a endpoints existentes

- `GET /mensajeria/{conversacion}` (show): agrega `reclamo_id` (reclamo abierto vinculado, o null). Si viene, la
  pantalla monta la ficha en lugar del aviso de bloqueo.
- `GET /mensajeria?reclamo={id}`: la bandeja abre la ficha de ese reclamo en el panel derecho (si tiene conversación, la
  abre a ella).
- `ventas/detalle`: insignia con enlace a `/mensajeria?reclamo={id}`.
