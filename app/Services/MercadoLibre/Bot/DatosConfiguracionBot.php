<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\User;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;

/**
 * Lo que muestra la pestaña "Bot de Mercado Libre" de Configuración & Ajustes: encendido (spec 119),
 * preguntas automáticas (spec 133), fuera de horario (spec 131) y los casos de post-venta (spec 126), con
 * sus interruptores para salir solos (spec 135).
 */
class DatosConfiguracionBot
{
    public function __construct(private CatalogoCasos $catalogo, private RespuestaFueraHorario $respuestaFueraHorario)
    {
    }

    /** @return array{configuracion: MercadoLibreBotConfiguracion, faltaClave: bool, casos: array, fueraHorario: array, preguntasAuto: array, postventaAuto: array} */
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
                'criterio' => self::criterio(),
            ],
            'postventaAuto' => [
                'activa' => (bool) $configuracion->postventa_automatica,
                'cambiado' => self::cambiadoPostventa($configuracion),
                'casos' => collect($this->catalogo->todos())->reject(fn ($c) => $c['modo'] === 'persona')
                    ->map(fn ($c, $codigo) => [
                        'activa' => $configuracion->casoAutomatico($codigo),
                        'cambiado' => self::cambiadoCaso($configuracion, $codigo),
                        'informe' => $configuracion->ultimo_informe['postventa'][$codigo] ?? null,
                    ])->all(),
                'informe_guardado' => isset($configuracion->ultimo_informe['postventa'])
                    ? $configuracion->ultimo_informe_en?->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i') : null,
                'informe_periodo' => isset($configuracion->ultimo_informe['postventa'])
                    ? 'del '.$configuracion->ultimo_informe['desde'].' al '.$configuracion->ultimo_informe['hasta'] : null,
                'criterio' => self::criterio(),
            ],
            // Spec 136: primer contacto del bot en los reclamos nuevos.
            'reclamosBot' => [
                'activa' => (bool) $configuracion->reclamos_primer_contacto,
                'cambiado' => self::cambiadoReclamos($configuracion),
                'textos' => $configuracion->textosReclamos(),
                'nombres' => (array) config('bot_mensajeria.reclamos.nombres', []),
                'tope' => (int) config('bot_mensajeria.reclamos.tope_por_dia', 30),
            ],
        ];
    }

    public static function cambiadoReclamos(MercadoLibreBotConfiguracion $configuracion): ?string
    {
        return self::cambiado($configuracion->reclamos_primer_contacto_en, $configuracion->reclamosPrimerContactoPor?->name);
    }

    /** @return array{min_medidas: int, min_proporcion: float} */
    private static function criterio(): array
    {
        return [
            'min_medidas' => (int) config('bot_mensajeria.criterio_automatico.min_medidas'),
            'min_proporcion' => (float) config('bot_mensajeria.criterio_automatico.min_buenas'),
        ];
    }

    public static function cambiadoPostventa(MercadoLibreBotConfiguracion $configuracion): ?string
    {
        return self::cambiado($configuracion->postventa_automatica_en, $configuracion->postventaAutomaticaPor?->name);
    }

    /** Sólo de los prendidos: al apagar un caso se saca de la lista. */
    public static function cambiadoCaso(MercadoLibreBotConfiguracion $configuracion, string $codigo): ?string
    {
        ['en' => $en, 'por' => $por] = $configuracion->casoAutomaticoCambio($codigo);

        return $en ? 'Prendido por '.(($por ? User::find($por)?->name : null) ?? 'el sistema').' el '
            .$en->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i').'.' : null;
    }

    private static function cambiado(?\DateTimeInterface $en, ?string $quien): ?string
    {
        return $en ? 'Cambiado por '.($quien ?? 'el sistema').' el '
            .\Illuminate\Support\Carbon::instance($en)->timezone((string) config('app.display_timezone'))->format('d/m/Y H:i').'.' : null;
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
