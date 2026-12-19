<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;

/**
 * Lo que muestra la pestaña "Bot de Mercado Libre" de Configuración & Ajustes: encendido (spec 119),
 * preguntas automáticas (spec 133), fuera de horario (spec 131) y los casos de post-venta (spec 126).
 */
class DatosConfiguracionBot
{
    public function __construct(private CatalogoCasos $catalogo, private RespuestaFueraHorario $respuestaFueraHorario)
    {
    }

    /** @return array{configuracion: MercadoLibreBotConfiguracion, faltaClave: bool, casos: array, fueraHorario: array, preguntasAuto: array} */
    public function paraVista(): array
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $informe = $configuracion->ultimo_informe['pregunta'] ?? null;

        return [
            'configuracion' => $configuracion,
            'faltaClave' => trim((string) config('bot_mensajeria.ia.api_key')) === '',
            'casos' => $this->catalogo->todos(),
            'fueraHorario' => [
                'activa' => $configuracion->fuera_horario_activa,
                'espera_minutos' => $configuracion->esperaFueraHorario(),
                'horario' => $configuracion->horarioAtencion(),
                'texto' => $configuracion->textoFueraHorario(),
                'vista_previa' => $this->respuestaFueraHorario->texto(),
            ],
            'preguntasAuto' => [
                'activa' => (bool) $configuracion->preguntas_automaticas,
                'cambiado' => self::cambiadoPreguntas($configuracion),
                'informe' => $informe ? $informe + [
                    'desde' => $configuracion->ultimo_informe['desde'] ?? null,
                    'hasta' => $configuracion->ultimo_informe['hasta'] ?? null,
                    'guardado' => $configuracion->ultimo_informe_en?->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i'),
                ] : null,
                'criterio' => [
                    'min_medidas' => (int) config('bot_mensajeria.criterio_automatico.min_medidas'),
                    'min_proporcion' => (float) config('bot_mensajeria.criterio_automatico.min_buenas'),
                ],
            ],
        ];
    }

    public static function cambiadoPreguntas(MercadoLibreBotConfiguracion $configuracion): ?string
    {
        if (! $configuracion->preguntas_automaticas_en) {
            return null;
        }

        $quien = $configuracion->preguntasAutomaticasPor?->name ?? 'el sistema';

        return 'Cambiado por '.$quien.' el '.$configuracion->preguntas_automaticas_en->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i').'.';
    }
}
