# Contrato: comandos del laboratorio

## `php artisan mensajeria:bot-probar`

```
mensajeria:bot-probar {mensaje* : uno o más mensajes del comprador (una tanda)}
    {--previo=* : mensajes anteriores, con prefijo "C:" (comprador) o "V:" (vendedor)}
    {--envio= : cadeteria | mercado_envios (vacío = desconocido)}
    {--botiquin : el producto es un botiquín}
    {--foto : la tanda trae una foto}
    {--humano-reciente : una persona contestó en las últimas 24 h}
    {--atendido=* : códigos de casos ya atendidos por el bot}
    {--json : salida JSON en lugar de tabla}
```

Salida (tabla): Caso detectado · Modo · Texto · Acción en el CRM · Motivo · Confianza · Modelo · Costo.
Código de salida 0 siempre que se pudo decidir (incluido "persona" por error de IA, que se muestra en
Motivo); 1 si falta configuración (clave) o el catálogo es inválido.

## `php artisan mensajeria:bot-examen`

```
mensajeria:bot-examen
    {--ruta= : carpeta de datos (default config bot_mensajeria.laboratorio.ruta_datos)}
    {--solo=* : números de conversación (1..N, orden del historial) a evaluar}
    {--fallidas : sólo las que fallaron en el último reporte}
    {--modelo= : pisa el modelo para esta corrida}
    {--tope= : pisa el tope de USD para esta corrida}
```

Antes de llamar a la IA valida que existan `historial.jsonl` y `etiquetas.json` (si no, lista lo que
falta y sale con 1, sin gastar). `contexto.json` es opcional (sin él, todo contexto es desconocido y
se avisa).

Salida:

```
Examen del bot — modelo openai/gpt-4o-mini — 132 conversaciones, 297 tandas
Aciertos: 126/132 (95,5 %)   Errores graves: 0   Fallas de IA: 0   Sin contexto: 3
Resultado: APROBADO (criterio ≥ 95 % y 0 graves)
Costo: USD 0,04   Duración: 3 min 12 s
Fallas:
  #36  esperado [factura, equivocado]  bot [factura]                 (tanda 2: persona — IA 'equivocado' 0,62 < 0,8)
  ...
Reporte: <ruta>/reportes/examen-20261214-221530.json
```

Código de salida: 0 aprobado, 2 no aprobado, 1 error de configuración/datos o tope de costo alcanzado.
La sección "Fallas" en consola muestra índices y códigos; el texto de los mensajes sólo va al reporte
JSON local.
