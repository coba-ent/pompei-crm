<?php

namespace App\Jobs;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Evalúa la tanda que termina en un mensaje del comprador (spec 126, research R1). El webhook
 * lo encola con demora: si mientras tanto entró otro mensaje, éste no hace nada y decide el
 * trabajo del último — así se contesta una sola vez por ráfaga.
 */
class EvaluarTandaMercadoLibre implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Menos que `retry_after` de la cola (90 s): si no, otro worker podría tomar el mismo trabajo. */
    public int $timeout = 80;

    public int $tries = 1;

    /** Ids y no modelos: si el mensaje se borró mientras esperaba, el trabajo termina sin error. */
    public function __construct(
        public readonly int $mensajeId,
        public readonly ?int $sugerenciaId = null, // fila "generando", sólo si se pidió a mano
    ) {}

    public function handle(SugeridorMercadoLibre $sugeridor): void
    {
        $conversacion = MercadoLibreMensaje::with('conversacion')->find($this->mensajeId)?->conversacion;

        // En una compra del otro lado hay un vendedor: el bot sólo sabe contestarle a compradores.
        if (! $conversacion || $conversacion->esCompra() || ! MercadoLibreBotConfiguracion::actual()->activo) {
            return;
        }

        if ($this->sugerenciaId !== null) {
            if ($pedida = MercadoLibreSugerencia::find($this->sugerenciaId)) {
                $sugeridor->evaluar($conversacion, $pedida);
            }

            return;
        }

        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->value('id');
        $yaDecidida = MercadoLibreSugerencia::where('ml_mensaje_id', $this->mensajeId)
            ->where('estado', '!=', MercadoLibreSugerencia::ERROR)->exists();

        if ((int) $ultimo === $this->mensajeId && ! $yaDecidida) {
            $sugeridor->evaluar($conversacion);
        }
    }

    /** Se quedó sin tiempo o murió: que la pantalla no quede en "Generando…". */
    public function failed(?Throwable $e): void
    {
        MercadoLibreSugerencia::where('ml_mensaje_id', $this->mensajeId)
            ->where('estado', MercadoLibreSugerencia::GENERANDO)->get()
            ->each(fn ($s) => app(SugeridorMercadoLibre::class)->fallo($s, 'No se pudo generar la sugerencia.'));
    }
}
