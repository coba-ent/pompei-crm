# Contrato: llamadas del CRM a la Graph API de Meta (spec 117)

Base: `https://graph.facebook.com/{version_api}`. Header `Authorization: Bearer {access_token}` salvo
indicación. `timeout(30)->connectTimeout(10)`, sin reintentos. Cada llamada → `wa_operaciones_log`
(saneado). Error de Meta: `{error:{message, type, code, error_subcode?, error_data?, fbtrace_id}}`;
`code ∈ {190, 10, 200}` o HTTP 401 → integración `caida`.

| Operación | Llamada | Uso |
|---|---|---|
| `probar_conexion` | `GET /{phone_number_id}?fields=display_phone_number,verified_name,name_status,status,quality_rating,whatsapp_business_manager_messaging_limit,code_verification_status` | FR-005 |
| `registrar_numero` | `POST /{phone_number_id}/register` `{"messaging_product":"whatsapp","pin":"123456"}` | FR-006 (PIN no se loguea) |
| `listar_plantillas` | `GET /{waba_id}/message_templates?fields=id,name,language,status,category,parameter_format,components,rejected_reason&limit=100` (+ `paging.next`) | FR-008 |
| `crear_sesion_subida` | `POST /{app_id}/uploads?file_name=ejemplo.pdf&file_length={bytes}&file_type=application/pdf` → `{"id":"upload:…"}` | R8 |
| `subir_ejemplo` | `POST /{upload_session_id}` headers `Authorization: OAuth {token}`, `file_offset: 0`, cuerpo binario → `{"h":"4::aW…"}` | R8 |
| `crear_plantilla` | `POST /{waba_id}/message_templates` (abajo) → `{"id","status","category"}` | FR-009 |
| `subir_media` | `POST /{phone_number_id}/media` multipart `messaging_product=whatsapp`, `type=application/pdf`, `file=@x.pdf` → `{"id":"<MEDIA_ID>"}` | FR-017 |
| `enviar_plantilla` | `POST /{phone_number_id}/messages` (abajo) → `{"messages":[{"id":"wamid…","message_status":"accepted"}]}` | FR-017, FR-025 |

## Crear plantilla sugerida

```json
{
  "name": "crm_envio_presupuesto",
  "language": "es_AR",
  "category": "UTILITY",
  "parameter_format": "positional",
  "components": [
    { "type": "HEADER", "format": "DOCUMENT", "example": { "header_handle": ["4::aW…"] } },
    { "type": "BODY",
      "text": "Hola {{1}}, te enviamos el presupuesto N° {{2}} del {{3}} por un total de {{4}}. Ante cualquier consulta, respondé este mensaje.",
      "example": { "body_text": [["Juan", "0001-00001234", "06/12/2026", "$ 125.400,00"]] } }
  ]
}
```

## Enviar documento

```json
{
  "messaging_product": "whatsapp",
  "recipient_type": "individual",
  "to": "+5491155556666",
  "type": "template",
  "template": {
    "name": "crm_envio_presupuesto",
    "language": { "code": "es_AR" },
    "components": [
      { "type": "header", "parameters": [
        { "type": "document", "document": { "id": "<MEDIA_ID>", "filename": "Presupuesto-1234.pdf" } } ] },
      { "type": "body", "parameters": [
        { "type": "text", "text": "Juan" },
        { "type": "text", "text": "0001-00001234" },
        { "type": "text", "text": "06/12/2026" },
        { "type": "text", "text": "$ 125.400,00" } ] }
    ]
  }
}
```

Plantilla `named`: cada parámetro del body lleva además `"parameter_name": "<variable>"`. Valores de
texto: sin saltos de línea ni tabs ni más de 4 espacios seguidos (regla de Meta), se sanean.
