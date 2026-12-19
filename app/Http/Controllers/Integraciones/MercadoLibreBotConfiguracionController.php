<?php

namespace App\Http\Controllers\Integraciones;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mensajeria\GuardarConfiguracionBotMercadoLibreRequest;
use App\Http\Requests\Mensajeria\GuardarFueraHorarioBotRequest;
use App\Http\Requests\Mensajeria\GuardarPreguntasAutomaticasRequest;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use Illuminate\Http\JsonResponse;

/**
 * Configuración & Ajustes → Bot de Mercado Libre: encendido (spec 119) y los casos con sus
 * textos, de sólo lectura (spec 126), y lo único que el bot manda sin que una persona apriete enviar,
 * cada cosa con su interruptor: la respuesta fuera de horario (spec 131) y las preguntas con respuesta
 * encontrada (spec 133).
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

        $informe = $configuracion->ultimo_informe['pregunta'] ?? null;
        $preguntasAuto = [
            'activa' => (bool) $configuracion->preguntas_automaticas,
            'cambiado' => $this->cambiadoPreguntas($configuracion),
            'informe' => $informe ? $informe + [
                'desde' => $configuracion->ultimo_informe['desde'] ?? null,
                'hasta' => $configuracion->ultimo_informe['hasta'] ?? null,
                'guardado' => $configuracion->ultimo_informe_en?->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i'),
            ] : null,
            'criterio' => [
                'min_medidas' => (int) config('bot_mensajeria.criterio_automatico.min_medidas'),
                'min_proporcion' => (float) config('bot_mensajeria.criterio_automatico.min_buenas'),
            ],
        ];

        return view('configuracion.mercadolibre.bot', compact('CurrentPage', 'configuracion', 'faltaClave', 'casos', 'fueraHorario', 'preguntasAuto'));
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

    /** Spec 133: prender o apagar las preguntas automáticas. Queda anotado quién y cuándo. */
    public function guardarPreguntasAutomaticas(GuardarPreguntasAutomaticasRequest $request): JsonResponse
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPreguntasAutomaticas($request->boolean('activa'), $request->user()->id);
        $configuracion->refresh();
        $activa = (bool) $configuracion->preguntas_automaticas;

        return response()->json(array_filter([
            'ok' => true,
            'activa' => $activa,
            'mensaje' => $activa
                ? 'Preguntas automáticas prendidas: el bot responde solo las que sabe.'
                : 'Preguntas automáticas apagadas: vuelven a quedar como sugerencia.',
            'cambiado' => $this->cambiadoPreguntas($configuracion),
            'aviso' => $activa && ! $configuracion->activo ? 'El bot está apagado: no va a salir nada hasta encenderlo.' : null,
        ], fn ($v) => $v !== null));
    }

    private function cambiadoPreguntas(MercadoLibreBotConfiguracion $configuracion): ?string
    {
        if (! $configuracion->preguntas_automaticas_en) {
            return null;
        }

        $quien = $configuracion->preguntasAutomaticasPor?->name ?? 'el sistema';

        return 'Cambiado por '.$quien.' el '.$configuracion->preguntas_automaticas_en->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i').'.';
    }
}
