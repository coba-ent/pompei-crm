<?php

namespace App\Services\MercadoLibre\Bot\Laboratorio;

use App\Services\MercadoLibre\Bot\MensajeTanda;
use App\Services\MercadoLibre\Bot\Tanda;

/**
 * Parte una conversación en tandas "como en vivo" (spec 125, research R5):
 * mensajes del comprador consecutivos separados por menos de `tanda_minutos`,
 * cortando cuando habla Pompei. Para cada tanda devuelve sólo lo previo.
 */
class ArmadorDeTandas
{
    /**
     * @param  list<MensajeTanda>  $mensajes  ordenados por fecha
     * @return list<array{tanda: Tanda, previos: list<MensajeTanda>, humano_reciente: bool, foto_previa: bool}>
     */
    public function armar(array $mensajes): array
    {
        $minutos = (int) config('bot_mensajeria.tanda_minutos', 10);
        $horas = (int) config('bot_mensajeria.ventana_humano_horas', 24);

        $tandas = [];
        $actual = [];
        $inicioActual = 0;

        $cerrar = function (int $hasta) use (&$tandas, &$actual, &$inicioActual, $mensajes, $horas) {
            if ($actual === []) {
                return;
            }
            $previos = array_slice($mensajes, 0, $inicioActual);
            $inicio = $actual[0]->fecha;
            $humano = false;
            $foto = false;
            foreach ($previos as $p) {
                if (! $p->esDelComprador() && $inicio && $p->fecha && $p->fecha->greaterThanOrEqualTo($inicio->subHours($horas))) {
                    $humano = true;
                }
                if ($p->esDelComprador() && $p->adjunto) {
                    $foto = true;
                }
            }
            $tandas[] = ['tanda' => new Tanda($actual), 'previos' => $previos, 'humano_reciente' => $humano, 'foto_previa' => $foto];
            $actual = [];
        };

        foreach ($mensajes as $i => $m) {
            if (! $m->esDelComprador()) {
                $cerrar($i);

                continue;
            }

            $ultimo = $actual[count($actual) - 1] ?? null;
            if ($ultimo && $ultimo->fecha && $m->fecha && $ultimo->fecha->diffInMinutes($m->fecha, true) >= $minutos) {
                $cerrar($i);
            }

            if ($actual === []) {
                $inicioActual = $i;
            }
            $actual[] = $m;
        }
        $cerrar(count($mensajes));

        return $tandas;
    }
}
