<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use Illuminate\Console\Command;

/**
 * Spec 127 (US2): cuando se aprueba una factura que un comprador había pedido, deja en la bandeja la
 * sugerencia para mandársela. Programado cada 5 minutos. Nunca envía.
 */
class BotFacturas extends Command
{
    protected $signature = 'mensajeria:bot-facturas';

    protected $description = 'Bot de ML: ofrece las facturas pedidas que ya se aprobaron';

    public function handle(SugerenciasDeFactura $sugerencias): int
    {
        $r = $sugerencias->revisar();
        $this->info("Pedidos de factura revisados: {$r['revisadas']} · sugerencias nuevas: {$r['creadas']} · con error: {$r['errores']}");

        return self::SUCCESS;
    }
}
