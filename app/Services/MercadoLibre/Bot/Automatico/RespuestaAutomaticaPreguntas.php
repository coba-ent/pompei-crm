<?php

namespace App\Services\MercadoLibre\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\EnvioRespuestaMercadoLibre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Respuesta automática de preguntas (spec 133): con el interruptor prendido, la respuesta que el bot
 * encontró se manda sola apenas está lista, después de revisar todo de nuevo (FR-003). Lo que no sabe
 * queda para una persona, como siempre. Mercado Libre admite una sola respuesta por pregunta: ante
 * cualquier duda, no sale.
 */
class RespuestaAutomaticaPreguntas
{
    public function __construct(
        private ClienteMercadoLibre $cliente,
        private EnvioRespuestaMercadoLibre $envio,
    ) {}

    /** Qué puede salir solo (research D3): una pregunta con respuesta encontrada, vigente y no pedida a mano. */
    public function saleSola(S $s): bool
    {
        $conversacion = $s->conversacion;

        return $conversacion !== null && ! $conversacion->esCompra() && $conversacion->tipo === 'pregunta'
            && $s->caso === S::PREGUNTA && $s->estado === S::LISTA && filled($s->texto_sugerido)
            && $s->pedida_por === null && $s->reemplazada_en === null && $s->descartada_en === null;
    }

    /** Al nacer la sugerencia: sólo con el interruptor ya prendido (lo anterior no sale solo). */
    public function programar(S $s): void
    {
        $s->loadMissing('conversacion');

        if (! MercadoLibreBotConfiguracion::actual()->preguntasAutomaticas() || $s->automatica !== null || ! $this->saleSola($s)) {
            return;
        }

        $s->update(['automatica' => S::AUTO_PROGRAMADA, 'automatica_en' => now(), 'automatica_detalle' => null]);

        EnviarRespuestaAutomatica::dispatch($s->id)->afterCommit();
    }

    /** Justo antes de enviar: vuelve a comprobar todo (research D4) y anota el resultado. */
    public function resolver(S $s): void
    {
        $s->refresh()->load(['conversacion', 'mensaje']);

        if ($s->automatica !== S::AUTO_PROGRAMADA) {
            return; // ya se resolvió: una sola vez por sugerencia
        }

        $configuracion = MercadoLibreBotConfiguracion::actual();

        if (! $configuracion->preguntasAutomaticas()) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'El interruptor de preguntas automáticas ya no estaba prendido.');

            return;
        }

        if ($configuracion->preguntas_automaticas_en && $s->created_at && $s->created_at->lt($configuracion->preguntas_automaticas_en)) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La pregunta llegó antes de prender el interruptor.');

            return;
        }

        if (! $this->saleSola($s) || $s->respuesta()->exists()) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La sugerencia ya no estaba vigente.');

            return;
        }

        $conversacion = $s->conversacion;

        if ($conversacion->estado === 'resuelta') {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La conversación se marcó resuelta.');

            return;
        }

        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        if (! $ultimo || $ultimo->origen !== 'comprador' || (int) $ultimo->id !== (int) $s->ml_mensaje_id) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'Alguien contestó o el comprador volvió a escribir.');

            return;
        }

        if ($this->enviadasHoy() >= (int) config('bot_mensajeria.preguntas.automaticas.tope_por_dia', 100)) {
            $this->marcar($s, S::AUTO_TOPE, 'Se alcanzó el tope de respuestas automáticas del día.');

            return;
        }

        $pregunta = $this->cliente->obtener('mensajeria_pregunta_detalle', '/questions/'.$s->mensaje?->ml_id);

        if ($pregunta->fallo() || ! is_array($pregunta->datos) || ! isset($pregunta->datos['status'])) {
            $this->marcar($s, S::AUTO_FALLIDA, 'No se pudo consultar la pregunta en Mercado Libre.');

            return;
        }

        if ($pregunta->datos['status'] !== 'UNANSWERED') {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'Mercado Libre la informa como '.$pregunta->datos['status'].'.');

            return;
        }

        $resultado = $this->envio->enviar($conversacion, (string) $s->texto_sugerido, null, $s->id, false, true);

        if ($resultado['ok']) {
            $this->marcar($s, S::AUTO_ENVIADA);

            return;
        }

        $this->marcar($s, S::AUTO_FALLIDA, mb_substr((string) ($resultado['message'] ?? 'Mercado Libre rechazó el envío.'), 0, 255));
        Log::warning('[bot-ml] no salió una respuesta automática', ['sugerencia' => $s->id, 'status' => $resultado['status'] ?? null]);
    }

    /** Las respuestas automáticas de preguntas que salieron hoy (desde las 00:00 de Argentina). */
    public function enviadasHoy(): int
    {
        $hoy = CarbonImmutable::now((string) config('app.display_timezone'))->startOfDay()->utc();

        // Sólo preguntas: la post-venta tiene su propio tope (spec 135).
        return S::where('caso', S::PREGUNTA)->where('automatica', S::AUTO_ENVIADA)->where('automatica_en', '>=', $hoy)->count();
    }

    private function marcar(S $s, string $estado, ?string $detalle = null): void
    {
        // Sólo desde "programada": si dos trabajos corren a la vez, uno solo gana.
        S::whereKey($s->id)->where('automatica', S::AUTO_PROGRAMADA)->update([
            'automatica' => $estado, 'automatica_en' => now(), 'automatica_detalle' => $detalle,
        ]);
        $s->refresh();
    }
}
