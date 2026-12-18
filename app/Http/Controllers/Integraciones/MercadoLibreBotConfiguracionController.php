<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\GuardarConfiguracionBotMercadoLibreRequest;
use App\Http\Requests\Mensajeria\GuardarFueraHorarioBotRequest;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use Illuminate\Http\JsonResponse;

/**
 * Configuración & Ajustes → Bot de Mercado Libre: encendido (spec 119) y los casos con sus
 * textos, de sólo lectura (spec 126), y la respuesta automática fuera de horario (spec 131), lo único
 * que el bot manda sin que una persona apriete enviar.
 */
class MercadoLibreBotConfiguracionController extends Controller
{
    public function index(CatalogoCasos $catalogo)
    {
        $CurrentPage = 'configuracion-mercadolibre-bot';
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $faltaClave = trim((string) config('bot_mensajeria.ia.api_key')) === '';
        $casos = $catalogo->todos();
        $fueraHorario = [
            'activa' => $configuracion->fuera_horario_activa,
            'espera_minutos' => $configuracion->esperaFueraHorario(),
            'horario' => $configuracion->horarioAtencion(),
            'texto' => $configuracion->textoFueraHorario(),
            'vista_previa' => app(RespuestaFueraHorario::class)->texto(),
        ];

        return view('configuracion.mercadolibre.bot', compact('CurrentPage', 'configuracion', 'faltaClave', 'casos', 'fueraHorario'));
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

    public function guardarFueraHorario(GuardarFueraHorarioBotRequest $request, RespuestaFueraHorario $respuesta, HorarioAtencion $horario): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $texto = trim((string) $request->input('texto'));
        $configuracion->update([
            'fuera_horario_activa' => $request->boolean('activa'),
            'fuera_horario_espera_minutos' => (int) $request->input('espera_minutos'),
            'horario_atencion' => $request->horario(),
            // Igual al de config = sin personalizar: si se mejora el texto por defecto, le llega.
            'fuera_horario_texto' => $texto === config('bot_mensajeria.fuera_horario.texto') ? null : $texto,
            'actualizada_por' => $request->user()->id,
            'actualizada_en' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => $configuracion->fuera_horario_activa ? 'Respuesta fuera de horario guardada y encendida.' : 'Respuesta fuera de horario guardada (apagada: sólo anota cuándo habría salido).',
            'vista_previa' => $respuesta->texto($texto, $horario->con($request->horario())),
            'aviso' => $configuracion->fuera_horario_activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ]);
    }
}
