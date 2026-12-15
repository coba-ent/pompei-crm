<?php

namespace App\Console\Commands;

use App\Services\MercadoLibre\Mensajeria\ImportadorHistorialMensajeria;
use Illuminate\Console\Command;

/**
 * Spec 124 (FR-017): trae a la bandeja las preguntas y mensajes post-venta de los últimos N días.
 * Idempotente; no marca nada como leído en Mercado Libre.
 */
class ImportarHistorialMensajeria extends Command
{
    protected $signature = 'mensajeria:importar-historial {--dias=30 : Cantidad de días hacia atrás}';

    protected $description = 'Trae de Mercado Libre las preguntas y mensajes post-venta de los últimos N días a la bandeja';

    public function handle(ImportadorHistorialMensajeria $importador): int
    {
        $r = $importador->importar((int) $this->option('dias'));

        if (! $r['ok']) {
            $this->error($r['error'] ?? 'No se pudo importar.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Preguntas: %d conversaciones / %d mensajes nuevos. Post-venta: %d / %d. Consultas fallidas: %d.',
            $r['conversaciones_preguntas'], $r['mensajes_preguntas'],
            $r['conversaciones_post_venta'], $r['mensajes_post_venta'], $r['fallidas']
        ));

        return self::SUCCESS;
    }
}
