<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\GuardarConfiguracionBotMercadoLibreRequest;
use App\Http\Requests\Mensajeria\GuardarFueraHorarioBotRequest;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomatica;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use Illuminate\Http\JsonResponse;

/**
 * Configuración & Ajustes → Bot de Mercado Libre: el modo del bot —Apagado, Sugerencias o Automático,
 * la única llave de lo que sale solo (spec 132)—, los casos con sus textos, de sólo lectura (spec 126),
 * y el horario y el texto de la respuesta fuera de horario (spec 131).
 */
class MercadoLibreBotConfiguracionController extends Controller
{
    public function index(CatalogoCasos $catalogo, RespuestaAutomatica $automatica)
    {
        $CurrentPage = 'configuracion-mercadolibre-bot';
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $faltaClave = trim((string) config('bot_mensajeria.ia.api_key')) === '';
        $casos = $catalogo->todos();
        $fueraHorario = [
            'espera_minutos' => $configuracion->esperaFueraHorario(),
            'horario' => $configuracion->horarioAtencion(),
            'texto' => $configuracion->textoFueraHorario(),
            'vista_previa' => app(RespuestaFueraHorario::class)->texto(),
        ];

        $modo = [
            'actual' => $configuracion->modo(),
            'cambiado' => $this->cambiado($configuracion),
            'lista' => $automatica->lista(),
            'informe' => $configuracion->ultimo_informe ? $configuracion->ultimo_informe + [
                'guardado' => $configuracion->ultimo_informe_en?->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i'),
            ] : null,
            'criterio' => (array) config('bot_mensajeria.criterio_automatico'),
        ];

        return view('configuracion.mercadolibre.bot', compact('CurrentPage', 'configuracion', 'faltaClave', 'casos', 'fueraHorario', 'modo'));
    }

    public function guardar(GuardarConfiguracionBotMercadoLibreRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarModo($request->validated('modo'), $request->user()->id);
        $modo = $configuracion->modo();

        return response()->json([
            'ok' => true,
            'modo' => $modo,
            'mensaje' => match ($modo) {
                MercadoLibreBotConfiguracion::APAGADO => 'Bot apagado.',
                MercadoLibreBotConfiguracion::SUGERENCIAS => 'Bot en modo sugerencias: no manda nada solo.',
                default => 'Modo automático activado: el bot contesta solo lo de la lista.',
            },
            'cambiado' => $this->cambiado($configuracion->fresh()),
        ]);
    }

    /** "Modo cambiado por X el dd/mm/aaaa hh:mm" (FR-008), o null si nadie lo cambió todavía. */
    private function cambiado(MercadoLibreBotConfiguracion $configuracion): ?string
    {
        if (! $configuracion->actualizada_en) {
            return null;
        }

        $quien = $configuracion->actualizadaPor?->name ?? 'el sistema';

        return 'Modo cambiado por '.$quien.' el '.$configuracion->actualizada_en->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i').'.';
    }

    public function guardarFueraHorario(GuardarFueraHorarioBotRequest $request, RespuestaFueraHorario $respuesta, HorarioAtencion $horario): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $texto = trim((string) $request->input('texto'));
        $configuracion->update([
            'fuera_horario_espera_minutos' => (int) $request->input('espera_minutos'),
            'horario_atencion' => $request->horario(),
            // Igual al de config = sin personalizar: si se mejora el texto por defecto, le llega.
            'fuera_horario_texto' => $texto === config('bot_mensajeria.fuera_horario.texto') ? null : $texto,
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => $configuracion->automatico()
                ? 'Respuesta fuera de horario guardada.'
                : 'Respuesta fuera de horario guardada (sale sólo con el modo automático; mientras, anota cuándo habría salido).',
            'vista_previa' => $respuesta->texto($texto, $horario->con($request->horario())),
        ]);
    }
}
