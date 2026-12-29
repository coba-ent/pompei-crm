# Contrato: primer contacto del bot en un reclamo

## Disparo
- `SincronizadorReclamos::procesar` (consulta cada 10 min y relectura por webhook) despacha
  `EvaluarPrimerContactoReclamo($reclamoId)` afterCommit cuando el reclamo está abierto y `primer_contacto_estado`
  es null. Job `tries=1`.

## Reglas (en orden; la primera que falla guarda `no_sale` + motivo, salvo 1 y 2, que no guardan nada)
1. Bot activo y `reclamos_primer_contacto` prendido (si no: no se toca, puede salir si lo prenden y el reclamo es posterior).
2. `abierto_en >= reclamos_primer_contacto_en` (anterior: no se toca nunca).
3. `tipo` ∈ {mediations, returns}; `etapa = claim`; `estado = opened`.
4. `send_message_to_complainant` en `acciones`.
5. Ningún `ml_reclamo_mensajes.remitente_rol = respondent`.
6. Tope: menos de 30 `enviado` con `primer_contacto_en` de hoy (hora AR); si se alcanzó → `no_sale` "Tope del día" (queda para responder).
7. Grupo con texto para la zona (`danado` exige zona conocida; los demás usan `cualquiera`).
8. Relectura en ML (`releer`); si falla → `fallido` "No se pudo leer el reclamo en Mercado Libre". Repetir 3–5.
9. Envío `RespuestaReclamo::enviarComoBot($reclamo, $texto)` → ok: `enviado` + mensaje `del_bot`; error: `fallido` + texto.

Sin reintentos. Registro en `ml_operaciones_log` con operación `reclamo_primer_contacto`.

## Textos
`config('bot_mensajeria.reclamos.textos')` (defaults de la spec FR-020) pisados por `ml_bot_configuracion.reclamos_textos`.
Validación al guardar: 1–2000 caracteres, sin teléfonos, mails ni links (mismo criterio que la spec 131).

## Configuración
`PUT /configuracion/mercadolibre/bot/reclamos-primer-contacto` `{activa: bool}` (admin) y
`PUT /configuracion/mercadolibre/bot/reclamos-textos` `{textos: {grupo: {zona: texto}}}` (admin). Toast con el
resultado; aviso si el bot está apagado.
