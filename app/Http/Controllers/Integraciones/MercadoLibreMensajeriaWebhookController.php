<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Jobs\GenerarSugerenciaMercadoLibre;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreOperacionLog;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recibe notificaciones de Mercado Libre (topics `questions`/`messages`,
 * spec 032, contracts/webhook-mercadolibre.md). Sin middleware de sesión,
 * responde rápido y de forma idempotente ante reintentos (FR-004).
 *
 * Estuvo desconectado (respondía 200 sin procesar) desde agosto hasta la spec 124
 * (14/12/2026), que vuelve a prender la bandeja. Las sugerencias de IA sólo se
 * encolan si el bot está activo.
 */
class MercadoLibreMensajeriaWebhookController extends Controller
{
    public function __construct(private readonly RecepcionMensajeMercadoLibre $recepcion) {}

    public function recibir(Request $request): JsonResponse
    {
        $applicationId = (string) $request->input('application_id');
        $clientId = (string) MercadoLibreConfiguracion::actual()->client_id;

        if ($clientId === '' || $applicationId !== $clientId) {
            return response()->json(['ok' => false], 401);
        }

        // Spec 124: la callback URL de la aplicación de ML es una sola para todos los topics; los
        // que no son de este módulo (órdenes, ítems, etc.) se ignoran sin auditar, para no llenar
        // la bitácora con notificaciones que nadie procesa acá.
        if (! in_array($request->input('topic'), ['questions', 'messages'], true)) {
            return response()->json(['ok' => true]);
        }

        // Auditoría del payload crudo (independiente de si el procesamiento tiene éxito):
        // el shape exacto de topic=messages sigue sin confirmarse (T008, contracts/webhook-mercadolibre.md)
        // — sin esto no hay forma de ver qué mandó ML realmente cuando algo falla.
        MercadoLibreOperacionLog::registrar([
            'operacion' => 'webhook_recibido',
            'metodo' => 'POST',
            'endpoint' => 'webhooks/mercadolibre',
            'sentido' => 'lectura',
            'resultado' => 'exito',
            'payload_bloqueado' => json_encode($request->all()),
        ]);

        $mensajesNuevos = $this->recepcion->procesar($request->all());

        // Spec 033, US2 (FR-004/FR-005): sólo mensajes del comprador disparan sugerencia — un
        // mensaje propio notificado por ML (enviado desde otro lado) no necesita borrador. El
        // dispatch() sólo encola, no bloquea la respuesta del webhook.
        if (MercadoLibreBotConfiguracion::actual()->activo) {
            foreach ($mensajesNuevos as $mensaje) {
                if ($mensaje->origen === 'comprador') {
                    GenerarSugerenciaMercadoLibre::dispatch($mensaje);
                }
            }
        }

        return response()->json(['ok' => true]);
    }
}
