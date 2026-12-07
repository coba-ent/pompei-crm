<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Services\Whatsapp\ProcesadorWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Spec 117 — webhook público de Meta (`/webhooks/whatsapp`). Contrato: `contracts/webhook-meta.md`.
 *
 * Se acepta aunque la función WhatsApp esté desactivada, para no perder estados ni mensajes
 * entrantes. La firma se calcula sobre el cuerpo **crudo**: re-serializar el JSON la rompe.
 */
class WhatsappWebhookController extends Controller
{
    public function verificar(Request $request): Response
    {
        $token = (string) WhatsappConfiguracion::instancia()->verify_token;
        $recibido = (string) $request->query('hub_verify_token', '');

        if ($request->query('hub_mode') !== 'subscribe' || $token === '' || ! hash_equals($token, $recibido)) {
            return response('Token de verificación inválido.', 403);
        }

        return response((string) $request->query('hub_challenge', ''), 200)->header('Content-Type', 'text/plain');
    }

    public function recibir(Request $request, ProcesadorWebhook $procesador): JsonResponse
    {
        $configuracion = WhatsappConfiguracion::instancia();
        $secreto = (string) $configuracion->app_secret;
        $firma = (string) $request->header('X-Hub-Signature-256', '');
        $cuerpo = $request->getContent();

        if ($secreto === '' || $firma === '' || ! hash_equals('sha256='.hash_hmac('sha256', $cuerpo, $secreto), $firma)) {
            return response()->json(['ok' => false], 403);
        }

        $configuracion->forceFill(['ultimo_webhook_en' => Carbon::now()])->saveQuietly();

        $payload = json_decode($cuerpo, true);
        if (is_array($payload)) {
            $procesador->procesar($payload);
        }

        return response()->json(['ok' => true]);
    }
}
