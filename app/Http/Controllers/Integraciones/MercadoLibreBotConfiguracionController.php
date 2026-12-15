<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\GuardarConfiguracionBotMercadoLibreRequest;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use Illuminate\Http\JsonResponse;

/**
 * Configuración & Ajustes → Bot de Mercado Libre: encendido (spec 119) y los casos con sus
 * textos, de sólo lectura (spec 126). El bot sugiere; nunca envía solo.
 */
class MercadoLibreBotConfiguracionController extends Controller
{
    public function index(CatalogoCasos $catalogo)
    {
        $CurrentPage = 'configuracion-mercadolibre-bot';
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $faltaClave = trim((string) config('bot_mensajeria.ia.api_key')) === '';
        $casos = $catalogo->todos();

        return view('configuracion.mercadolibre.bot', compact('CurrentPage', 'configuracion', 'faltaClave', 'casos'));
    }

    public function guardar(GuardarConfiguracionBotMercadoLibreRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->update([
            'activo' => $request->boolean('activo'),
            'actualizada_por' => $request->user()->id,
            'actualizada_en' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => $configuracion->activo ? 'Bot encendido.' : 'Bot apagado.',
        ]);
    }
}
