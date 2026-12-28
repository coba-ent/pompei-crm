<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Reclamos\SincronizadorReclamos;
use Illuminate\Console\Command;

/** Spec 134 — trae y actualiza los reclamos de Mercado Libre. Sólo lee. Cada 10 minutos. */
class SincronizarReclamosMercadoLibre extends Command
{
    protected $signature = 'mercadolibre:sincronizar-reclamos {--inicial : abiertos + cerrados de los últimos 90 días}';

    protected $description = 'Trae los reclamos de Mercado Libre en que la cuenta es la parte reclamada';

    public function handle(SincronizadorReclamos $sincronizador): int
    {
        $r = $sincronizador->sincronizar((bool) $this->option('inicial'));
        $this->info("Reclamos — nuevos: {$r['nuevos']}, actualizados: {$r['actualizados']}, cerrados: {$r['cerrados']}, errores: {$r['errores']}.");

        return self::SUCCESS;
    }
}
