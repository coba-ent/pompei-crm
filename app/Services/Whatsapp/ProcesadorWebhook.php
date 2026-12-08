<?php

namespace App\Services\Whatsapp;

use App\Enums\Whatsapp\EstadoMensaje;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Services\Seguimientos\RespuestasSeguimiento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Spec 117 — procesa un POST (ya autenticado por firma) del webhook de Meta.
 *
 * Cada ítem se procesa por separado: si uno falla se loguea y se sigue, porque ante cualquier
 * respuesta distinta de 200 Meta reintenta el lote completo durante 7 días. Todo es idempotente
 * (duplicados y desorden son normales). Contrato: `contracts/webhook-meta.md`.
 */
class ProcesadorWebhook
{
    public function __construct(
        private readonly TraductorErroresWhatsapp $traductor,
        private readonly ResolutorClientePorTelefono $resolutor,
        private readonly RespuestasSeguimiento $seguimientos,
    ) {}

    public function procesar(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entrada) {
            foreach ($entrada['changes'] ?? [] as $cambio) {
                $campo = $cambio['field'] ?? null;
                $valor = $cambio['value'] ?? [];

                $this->seguro(fn () => match ($campo) {
                    'messages' => $this->mensajes($valor),
                    'message_template_status_update' => $this->estadoPlantilla($valor),
                    'template_category_update' => $this->categoriaPlantilla($valor),
                    default => null,
                });
            }
        }
    }

    private function mensajes(array $valor): void
    {
        foreach ($valor['statuses'] ?? [] as $status) {
            $this->seguro(fn () => $this->estado($status));
        }

        $contactos = collect($valor['contacts'] ?? []);
        foreach ($valor['messages'] ?? [] as $mensaje) {
            $this->seguro(fn () => $this->entrante($mensaje, $contactos));
        }
    }

    private function estado(array $status): void
    {
        $wamid = $status['id'] ?? null;
        $nuevo = EstadoMensaje::desdeMeta((string) ($status['status'] ?? ''));
        if (! $wamid || ! $nuevo) {
            return;
        }

        $mensaje = WhatsappMensaje::query()->where('wamid', $wamid)->first();
        if (! $mensaje) {
            return; // Mensaje enviado desde otra herramienta: no es nuestro.
        }

        $extra = [];
        if (isset($status['pricing'])) {
            $extra['categoria_facturacion'] = $status['pricing']['category'] ?? null;
            $extra['facturable'] = isset($status['pricing']['billable']) ? (bool) $status['pricing']['billable'] : null;
        }

        if ($nuevo === EstadoMensaje::Fallido) {
            $error = $status['errors'][0] ?? [];
            $codigo = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null;
            $extra['error_codigo'] = $codigo !== null ? (string) $codigo : null;
            $extra['error_mensaje'] = mb_substr($this->traductor->traducir(
                $codigo,
                $error['message'] ?? ($error['title'] ?? null),
                $error['error_data']['details'] ?? null,
            ), 0, 500);
        }

        $mensaje->aplicarEstado($nuevo, self::fecha($status['timestamp'] ?? null), $extra);

        // Spec 118: rechazos de marketing (baja voluntaria / tope por persona) sobre un seguimiento.
        if ($nuevo === EstadoMensaje::Fallido) {
            $this->seguimientos->fallido($mensaje->refresh());
        }
    }

    private function entrante(array $m, $contactos): void
    {
        $wamid = $m['id'] ?? null;
        if (! $wamid || WhatsappMensaje::query()->where('wamid', $wamid)->exists()) {
            return;
        }

        $desde = (string) ($m['from'] ?? '');
        $contacto = $contactos->first(fn ($c) => ($c['wa_id'] ?? null) === $desde) ?? $contactos->first() ?? [];
        $tipo = (string) ($m['type'] ?? 'unsupported');
        $media = in_array($tipo, ['image', 'document', 'audio', 'video', 'sticker'], true) ? ($m[$tipo] ?? []) : [];
        $respondeA = $m['context']['id'] ?? null;

        $clienteId = $desde !== '' ? $this->resolutor->resolver($desde) : null;
        if (! $clienteId && $respondeA) {
            $clienteId = WhatsappMensaje::query()->where('wamid', $respondeA)->value('cliente_id');
        }

        $entrante = WhatsappMensaje::create([
            'direccion' => WhatsappMensaje::ENTRANTE,
            'wamid' => $wamid,
            'telefono' => $desde !== '' ? '+'.ltrim($desde, '+') : '',
            'bsuid' => $contacto['user_id'] ?? ($m['from_user_id'] ?? null),
            'nombre_perfil' => isset($contacto['profile']['name']) ? mb_substr((string) $contacto['profile']['name'], 0, 150) : null,
            'cliente_id' => $clienteId,
            'tipo' => mb_substr($tipo, 0, 20),
            'cuerpo' => self::cuerpo($m, $tipo),
            'archivo_nombre' => isset($media['filename']) ? mb_substr((string) $media['filename'], 0, 255) : null,
            'media_id' => $media['id'] ?? null,
            'media_mime' => $media['mime_type'] ?? null,
            'responde_a_wamid' => $respondeA,
            'estado' => EstadoMensaje::Recibido,
            'meta_timestamp' => self::fecha($m['timestamp'] ?? null),
        ]);

        // Spec 118 (R9): ¿es la respuesta a un seguimiento?
        $this->seguimientos->entrante($entrante);
    }

    private function estadoPlantilla(array $valor): void
    {
        $plantilla = WhatsappPlantilla::query()->where('meta_id', (string) ($valor['message_template_id'] ?? ''))->first();
        if (! $plantilla) {
            return; // La trae la próxima sincronización.
        }

        $motivo = $valor['reason'] ?? null;
        $plantilla->forceFill([
            'estado' => strtoupper((string) ($valor['event'] ?? $plantilla->estado)),
            'motivo_rechazo' => is_string($motivo) && $motivo !== '' && strtoupper($motivo) !== 'NONE' ? mb_substr($motivo, 0, 255) : null,
        ])->save();
    }

    private function categoriaPlantilla(array $valor): void
    {
        $plantilla = WhatsappPlantilla::query()->where('meta_id', (string) ($valor['message_template_id'] ?? ''))->first();
        if ($plantilla && ! empty($valor['new_category'])) {
            $plantilla->forceFill(['categoria' => strtoupper((string) $valor['new_category'])])->save();
        }
    }

    private static function cuerpo(array $m, string $tipo): ?string
    {
        $texto = match ($tipo) {
            'text' => $m['text']['body'] ?? null,
            'image', 'document', 'video' => $m[$tipo]['caption'] ?? null,
            'button' => $m['button']['text'] ?? null,
            'interactive' => $m['interactive']['button_reply']['title'] ?? ($m['interactive']['list_reply']['title'] ?? null),
            'reaction' => $m['reaction']['emoji'] ?? null,
            'location' => isset($m['location']) ? trim(($m['location']['name'] ?? '').' '.($m['location']['latitude'] ?? '').','.($m['location']['longitude'] ?? '')) : null,
            default => null,
        };

        return $texto ?? match ($tipo) {
            'image' => '[Imagen]',
            'document' => '[Documento]',
            'audio' => '[Audio]',
            'video' => '[Video]',
            'sticker' => '[Sticker]',
            default => '['.$tipo.']',
        };
    }

    private static function fecha(mixed $timestamp): ?Carbon
    {
        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }

    private function seguro(callable $accion): void
    {
        try {
            $accion();
        } catch (\Throwable $e) {
            Log::warning('[whatsapp-webhook] '.$e->getMessage(), ['excepcion' => $e::class]);
        }
    }
}
