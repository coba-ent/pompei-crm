# Contrato: interruptores de post-venta automática

Rutas bajo `configuracion/mercadolibre` (middleware de Configuración), sólo administradores (403 si no).

## PUT `bot/postventa-automatica`
Request: `activa` (required, boolean 1/0).
Response 200: `{ok: true, activa: bool, mensaje: string, cambiado: "Cambiado por X el dd/mm/aaaa hh:mm.", aviso?: string}`
(`aviso` si el bot está apagado). 422 `{ok:false, message, errors}` si falta o no es boolean.

## PUT `bot/postventa-automatica/casos/{caso}`
`{caso}` = código de un caso atendible del catálogo (404 si no existe o es de "lo ve una persona").
Request: `activa` (required, boolean).
Response 200: `{ok: true, caso: string, activa: bool, mensaje: string, cambiado: string, aviso?: string}` (`aviso` si el
general o el bot están apagados).
