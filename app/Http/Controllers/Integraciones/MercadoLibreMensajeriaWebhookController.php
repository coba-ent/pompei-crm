<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Jobs\ReleerReclamoMercadoLibre;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreOperacionLog;
use App\Services\MercadoLibre\Bot\EncoladorEvaluaciones;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recibe notificaciones de Mercado Libre (topics `questions`/`messages`,
 * spec 032, contracts/webhook-mercadolibre.md). Sin middleware de sesión,
 * responde rápido y de forma idempotente ante reintentos (FR-004).
 *
 * Estuvo desconectado (respondía 200 sin procesar) desde agosto hasta la spec 124
 * (14/12/2026), que vuelve a prender la bandeja. Si el bot está activo,
 * encola la evaluación de lo recibido (spec 126); el bot sólo sugiere, no contesta.
 */
class MercadoLibreMensajeriaWebhookController extends Controller
{
    public function __construct(
        private readonly RecepcionMensajeMercadoLibre $recepcion,
        private readonly EncoladorEvaluaciones $bot,
    ) {}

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
        // Spec 136: avisos de reclamos. Se relee el reclamo en la cola; acá sólo se audita y se responde rápido.
        if (in_array($request->input('topic'), ['claims', 'claims_actions'], true)) {
            return $this->reclamo($request);
        }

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

        $this->bot->encolar($this->recepcion->procesar($request->all()));

        return response()->json(['ok' => true]);
    }

    private function reclamo(Request $request): JsonResponse
    {
        MercadoLibreOperacionLog::registrar([
            'operacion' => 'webhook_recibido',
            'metodo' => 'POST',
            'endpoint' => 'webhooks/mercadolibre',
            'sentido' => 'lectura',
            'resultado' => 'exito',
            'payload_bloqueado' => json_encode($request->all()),
        ]);

        $cuenta = (string) MercadoLibreCuenta::conectada()->value('ml_user_id');
        $claimId = preg_match('/(\d+)\D*$/', (string) $request->input('resource'), $m) ? (int) $m[1] : 0;

        if ($cuenta !== '' && (string) $request->input('user_id') === $cuenta && $claimId > 0) {
            ReleerReclamoMercadoLibre::dispatch($claimId);
        }

        return response()->json(['ok' => true]);
    }
}
