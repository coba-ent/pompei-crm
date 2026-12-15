<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Mensajeria\RelectorConversaciones;
use Illuminate\Console\Command;

/** Trae lo que el negocio contestó desde Mercado Libre, que ML no avisa. Sólo lee. */
class ReleerMensajeria extends Command
{
    protected $signature = 'mensajeria:releer';

    protected $description = 'Vuelve a leer en Mercado Libre las conversaciones de venta pendientes';

    public function handle(RelectorConversaciones $relector): int
    {
        $this->info("Mensajes nuevos: {$relector->todas()}.");

        return self::SUCCESS;
    }
}
