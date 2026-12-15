<?php

namespace App\Services\MercadoLibre\Bot\Laboratorio;

use App\Services\MercadoLibre\Bot\ArmadorDeTandas;
use App\Services\MercadoLibre\Bot\ContextoTanda;
use App\Services\MercadoLibre\Bot\Decision;
use App\Services\MercadoLibre\Bot\MotorDecision;

/**
 * Examen del bot sobre las conversaciones reales (spec 125, FR-008…FR-011,
 * research R4). Recorre cada conversación tanda por tanda, decide con lo previo
 * y puntúa a nivel conversación:
 *  - acierto: casos atendidos por el bot == etiquetas ∩ casos atendibles
 *    (un caso detectado que no tuvo texto por falta de contexto cuenta como detectado);
 *  - error grave: contestar SOLO (modo automático) un caso que no está en las etiquetas.
 */
class ExamenBot
{
    public function __construct(
        private readonly MotorDecision $motor,
        private readonly ArmadorDeTandas $armador,
    ) {}

    /**
     * @param  list<int>|null  $solo  números de conversación a evaluar (null = todas)
     * @param  callable|null  $progreso  fn(int $hechas, int $total)
     */
    public function correr(DatosExamen $datos, ?array $solo = null, ?string $modelo = null, ?float $tope = null, ?callable $progreso = null): array
    {
        $tope ??= (float) config('bot_mensajeria.ia.tope_usd_por_corrida', 2);
        $atendibles = $this->motor->catalogo()->casosAtendibles();
        $inicio = microtime(true);

        $conversaciones = array_values(array_filter($datos->conversaciones,
            fn ($c) => $solo === null || in_array($c['numero'], $solo, true)));

        $resultados = [];
        $costo = 0.0;
        $cortado = false;

        foreach ($conversaciones as $i => $c) {
            if ($costo >= $tope) {
                $cortado = true;
                break;
            }

            $envio = $c['contexto']['envio'] ?? null;
            $botiquin = isset($c['contexto']['botiquin']) ? (bool) $c['contexto']['botiquin'] : null;

            $atendidos = [];
            $detectadosSinContexto = [];
            $derivada = false;
            $grave = false;
            $fallaIa = false;
            $detalle = [];

            foreach ($this->armador->armar($c['mensajes']) as $t) {
                $contexto = new ContextoTanda(
                    previos: $t['previos'], envio: $envio, botiquin: $botiquin, fotoPrevia: $t['foto_previa'],
                    humanoReciente: $t['humano_reciente'], atendidos: $atendidos, derivada: $derivada,
                );
                $d = $this->motor->decidir($t['tanda'], $contexto, $modelo);
                $costo += $d->costoUsd;

                if ($d->atiende() && $d->casoDetectado) {
                    $atendidos[] = $d->casoDetectado;
                }
                if ($d->faltaContexto && $d->casoDetectado) {
                    $detectadosSinContexto[] = $d->casoDetectado;
                }
                if ($d->deriva) {
                    $derivada = true;
                }
                if ($d->modo === Decision::AUTOMATICO && ! in_array($d->casoDetectado, $c['etiquetas'], true)) {
                    $grave = true;
                }
                if ($d->error !== null) {
                    $fallaIa = true;
                }

                $detalle[] = ['texto' => $t['tanda']->texto(), 'adjunto' => $t['tanda']->tieneAdjunto()] + $d->toArray();
            }

            $esperados = array_values(array_intersect(array_unique($c['etiquetas']), $atendibles));
            $bot = array_values(array_unique(array_merge($atendidos, $detectadosSinContexto)));
            sort($esperados);
            sort($bot);

            $resultados[] = [
                'numero' => $c['numero'], 'pack' => $c['pack'], 'etiquetas' => $c['etiquetas'],
                'esperados' => $esperados, 'bot' => $bot, 'acierto' => $esperados === $bot,
                'grave' => $grave, 'falla_ia' => $fallaIa, 'sin_contexto' => $detectadosSinContexto !== [],
                'tandas' => $detalle,
            ];

            if ($progreso) {
                $progreso($i + 1, count($conversaciones));
            }
        }

        $total = count($resultados);
        $aciertos = count(array_filter($resultados, fn ($r) => $r['acierto']));
        $graves = count(array_filter($resultados, fn ($r) => $r['grave']));
        $porcentaje = $total ? round($aciertos * 100 / $total, 1) : 0.0;

        return [
            'fecha' => now()->toIso8601String(),
            'modelo' => $modelo ?: (string) config('bot_mensajeria.ia.modelo'),
            'umbral' => (float) config('bot_mensajeria.ia.umbral_confianza').' / sugerencia '.(float) config('bot_mensajeria.ia.umbral_sugerencia'),
            'conversaciones' => $total,
            'tandas' => array_sum(array_map(fn ($r) => count($r['tandas']), $resultados)),
            'aciertos' => $aciertos,
            'porcentaje' => $porcentaje,
            'graves' => $graves,
            'fallas_ia' => count(array_filter($resultados, fn ($r) => $r['falla_ia'])),
            'sin_contexto' => count(array_filter($resultados, fn ($r) => $r['sin_contexto'])),
            'aprobado' => ! $cortado && $total > 0 && $porcentaje >= 95 && $graves === 0,
            'cortado_por_tope' => $cortado,
            'costo_usd' => round($costo, 6),
            'duracion_segundos' => (int) round(microtime(true) - $inicio),
            'resultados' => $resultados,
        ];
    }
}
