<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOperacionLog;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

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

        try {
            $this->encolarBot($mensajesNuevos);
        } catch (Throwable $e) {
            // El mensaje ya está guardado: una falla del bot no puede hacer fallar la recepción (FR-029).
            Log::warning('[bot-ml] no se pudo encolar la evaluación', ['error' => class_basename($e)]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Spec 126 (R1): una evaluación por conversación post-venta con mensajes nuevos del comprador,
     * con demora para que termine de escribir. Las preguntas pre-venta no tienen sugerencias.
     *
     * @param  list<MercadoLibreMensaje>  $mensajes
     */
    private function encolarBot(array $mensajes): void
    {
        $delComprador = collect($mensajes)->where('origen', 'comprador');

        if ($delComprador->isEmpty() || ! MercadoLibreBotConfiguracion::actual()->activo) {
            return;
        }

        $postVenta = MercadoLibreConversacion::whereKey($delComprador->pluck('ml_conversacion_id')->unique())
            ->where('tipo', 'post_venta')->pluck('id')->all();

        $delComprador->whereIn('ml_conversacion_id', $postVenta)
            ->groupBy('ml_conversacion_id')
            ->each(fn ($grupo) => EvaluarTandaMercadoLibre::dispatch(
                $grupo->sortBy([['enviado_en', 'asc'], ['id', 'asc']])->last()->id
            )->delay(now()->addSeconds((int) config('bot_mensajeria.espera_segundos', 60))));
    }
}
