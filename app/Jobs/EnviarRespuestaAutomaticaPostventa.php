<?php

namespace App\Jobs;

use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPostventa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manda sola la respuesta de post-venta de un caso prendido (spec 135). Sin reintentos: un mensaje en Mercado
 * Libre no se puede borrar, y una falla deja la sugerencia a la vista para una persona.
 */
class EnviarRespuestaAutomaticaPostventa implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 80;

    public int $tries = 1;

    public function __construct(public readonly int $sugerenciaId) {}

    public function handle(RespuestaAutomaticaPostventa $respuesta): void
    {
        $s = MercadoLibreSugerencia::find($this->sugerenciaId);

        if (! $s) {
            return;
        }

        try {
            $respuesta->resolver($s);
        } catch (Throwable $e) {
            // Sólo la clase: el mensaje de una excepción puede traer el texto del comprador (FR-014).
            Log::warning('[bot-ml] falló una respuesta automática de post-venta', ['sugerencia' => $s->id, 'error' => class_basename($e)]);
            MercadoLibreSugerencia::whereKey($s->id)->where('automatica', MercadoLibreSugerencia::AUTO_PROGRAMADA)
                ->update(['automatica' => MercadoLibreSugerencia::AUTO_FALLIDA, 'automatica_en' => now(), 'automatica_detalle' => 'Error interno ('.class_basename($e).').']);
        }
    }
}
