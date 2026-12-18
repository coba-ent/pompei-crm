<?php

namespace App\Jobs;

use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\FueraHorario\RespuestaFueraHorario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pasada la espera, manda (o simula) la respuesta fuera de horario de una pregunta (spec 131).
 * Sin reintentos: una respuesta gastada no se recupera, y una falla queda para una persona.
 */
class EnviarRespuestaFueraHorario implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 80;

    public int $tries = 1;

    public function __construct(public readonly int $sugerenciaId) {}

    public function handle(RespuestaFueraHorario $respuesta): void
    {
        $s = MercadoLibreSugerencia::with(['conversacion', 'mensaje'])->find($this->sugerenciaId);

        if (! $s) {
            return;
        }

        try {
            $respuesta->resolver($s);
        } catch (Throwable $e) {
            // Sólo la clase: el mensaje de una excepción puede traer el texto del comprador (FR-013).
            Log::warning('[bot-ml] falló la respuesta fuera de horario', ['sugerencia' => $s->id, 'error' => class_basename($e)]);
            MercadoLibreSugerencia::whereKey($s->id)->where('fuera_horario', MercadoLibreSugerencia::FH_PROGRAMADA)
                ->update(['fuera_horario' => MercadoLibreSugerencia::FH_FALLIDA, 'fuera_horario_en' => now(), 'fuera_horario_detalle' => 'Error interno ('.class_basename($e).').']);
        }
    }
}
