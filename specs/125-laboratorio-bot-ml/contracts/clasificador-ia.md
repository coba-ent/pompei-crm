# Contrato: clasificador por IA

Interfaz `App\Services\MercadoLibre\Bot\ClasificadorIa`:

```php
public function clasificar(Tanda $tanda, ContextoTanda $contexto, CatalogoCasos $catalogo): ResultadoClasificacion;
// ResultadoClasificacion: caso (string|null), confianza (float|null), motivo (string), costoUsd (float), error (string|null), modelo (string)
```

Implementación `ClasificadorIaCompatibleOpenAi`:

**Request** `POST {ia.base_uri}/chat/completions`, `Authorization: Bearer {ia.api_key}`, timeout
`ia.timeout_segundos`:

```json
{
  "model": "openai/gpt-4o-mini",
  "temperature": 0,
  "response_format": {"type": "json_object"},
  "usage": {"include": true},
  "messages": [
    {"role": "system", "content": "<rol + lista de casos (código: descripción y ejemplos) + 'otro' + formato JSON obligatorio>"},
    {"role": "user", "content": "Conversación previa:\nComprador: ...\nVendedor: ...\n\nMensajes a clasificar:\n- ...\n[El comprador adjuntó una foto]"}
  ]
}
```

**Respuesta esperada** (contenido del mensaje): `{"caso": "factura", "confianza": 0.94, "motivo": "pide factura A con CUIT"}`.

**Errores → `error` no nulo, `caso` null** (el motor decide persona):
HTTP ≠ 2xx, timeout, contenido no JSON, `caso` fuera del catálogo y distinto de "otro", `confianza`
ausente o fuera de [0, 1]. `costoUsd` = `usage.cost` si viene, si no 0.

Nunca se registra en logs el contenido de los mensajes ni la clave.
