<?php

namespace App\Services\MercadoLibre\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Decision;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\EnvioRespuestaMercadoLibre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Modo automático general del bot (spec 132): con el modo Automático, lo que sale solo se manda
 * apenas el bot tiene lista la sugerencia, después de revisar todo de nuevo (FR-003). Un solo lugar
 * decide qué sale solo (`saleSola`), y la misma regla arma la lista de la pantalla (`lista`).
 */
class RespuestaAutomatica
{
    public function __construct(
        private ClienteMercadoLibre $cliente,
        private EnvioRespuestaMercadoLibre $envio,
        private FacturasDeLaCompra $facturas,
    ) {}

    /**
     * Lo que sale solo (FR-002): post-venta con caso automático y texto listo (factura adjunta incluida) y
     * pregunta con respuesta encontrada. Nunca lo pedido a mano ni las compras de Pompei.
     */
    public function saleSola(S $s): bool
    {
        $conversacion = $s->conversacion;

        if (! $conversacion || $conversacion->esCompra() || $s->estado !== S::LISTA || blank($s->texto_sugerido)
            || $s->pedida_por !== null || $s->reemplazada_en !== null || $s->descartada_en !== null) {
            return false;
        }

        return $conversacion->tipo === 'pregunta'
            ? $s->caso === S::PREGUNTA
            : $s->modo === Decision::AUTOMATICO;
    }

    /** Al nacer la sugerencia: sólo con el modo Automático ya activo (lo anterior no sale solo). */
    public function programar(S $s): void
    {
        $s->loadMissing('conversacion');

        if (! MercadoLibreBotConfiguracion::actual()->automatico() || $s->automatica !== null || ! $this->saleSola($s)) {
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

        if (! MercadoLibreBotConfiguracion::actual()->automatico()) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'El modo automático ya no estaba activo.');

            return;
        }

        $conversacion = $s->conversacion;

        if (! $this->saleSola($s) || $s->respuesta()->exists()) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La sugerencia ya no estaba vigente.');

            return;
        }

        if ($conversacion->estado === 'resuelta') {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La conversación se marcó resuelta.');

            return;
        }

        if ($motivo = $this->cambioLaConversacion($s)) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, $motivo);

            return;
        }

        if ($this->enviadasHoy() >= (int) config('bot_mensajeria.automatico.tope_por_dia', 100)) {
            $this->marcar($s, S::AUTO_TOPE, 'Se alcanzó el tope de respuestas automáticas del día.');

            return;
        }

        if ($conversacion->tipo === 'pregunta') {
            $pregunta = $this->cliente->obtener('mensajeria_pregunta_detalle', '/questions/'.$s->mensaje?->ml_id);

            if ($pregunta->fallo() || ! is_array($pregunta->datos) || ! isset($pregunta->datos['status'])) {
                $this->marcar($s, S::AUTO_FALLIDA, 'No se pudo consultar la pregunta en Mercado Libre.');

                return;
            }

            if ($pregunta->datos['status'] !== 'UNANSWERED') {
                $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'Mercado Libre la informa como '.$pregunta->datos['status'].'.');

                return;
            }
        }

        $resultado = $this->envio->enviar($conversacion, (string) $s->texto_sugerido, null, $s->id, $s->idsAdjuntos() !== [], true);

        if ($resultado['ok']) {
            $this->marcar($s, S::AUTO_ENVIADA);

            return;
        }

        $this->marcar($s, S::AUTO_FALLIDA, mb_substr((string) ($resultado['message'] ?? 'Mercado Libre rechazó el envío.'), 0, 255));
        Log::warning('[bot-ml] no salió una respuesta automática', ['sugerencia' => $s->id, 'status' => $resultado['status'] ?? null]);
    }

    /**
     * Lo que muestra la configuración (contrato): qué sale solo, qué sigue siendo sugerencia y qué
     * queda siempre para una persona, desde el catálogo vigente.
     *
     * @return array{sale_solo: list<array{titulo: string, detalle: ?string}>, sugerencia: list<string>, persona: list<string>}
     */
    public function lista(): array
    {
        $casos = collect((array) config('bot_mensajeria.casos'));
        $nombres = fn (string $modo) => $casos->where('modo', $modo)->pluck('nombre')->values()->all();

        $saleSolo = $casos->where('modo', 'automatico')->map(fn ($c, $codigo) => [
            'titulo' => 'Post-venta: '.$c['nombre'],
            'detalle' => $codigo === 'factura' ? 'Con la factura adjunta si ya está hecha, también cuando se aprueba después.' : null,
        ])->values()->all();

        $saleSolo[] = ['titulo' => 'Preguntas de publicaciones', 'detalle' => 'Cuando el bot encuentra la respuesta en la publicación o en el CRM.'];
        $saleSolo[] = ['titulo' => 'Fuera de horario', 'detalle' => 'Si no encontró la respuesta a una pregunta, el aviso para que vuelvan a preguntar ('.app(HorarioAtencion::class)->enPalabras().').'];

        return [
            'sale_solo' => $saleSolo,
            'sugerencia' => $nombres('sugerencia'),
            'persona' => array_merge($nombres('persona'), ['Riesgo o queja seria', 'Lo que el bot no reconoce', 'Mensajes de las compras de Pompei']),
        ];
    }

    /** Null si la conversación sigue como cuando nació la sugerencia; si no, el motivo. */
    private function cambioLaConversacion(S $s): ?string
    {
        $conversacion = $s->conversacion;

        if ($s->esPosterior()) {
            // Nace cuando ya se contestó: vale si esas facturas no salieron y el comprador no escribió después.
            if (array_diff($s->idsAdjuntos(), $this->facturas->enviadas($conversacion)) === []) {
                return 'Esas facturas ya se habían mandado.';
            }

            return $conversacion->mensajes()->where('origen', 'comprador')->where('enviado_en', '>', $s->created_at)->exists()
                ? 'El comprador volvió a escribir.'
                : null;
        }

        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        return $ultimo && $ultimo->origen === 'comprador' && (int) $ultimo->id === (int) $s->ml_mensaje_id
            ? null
            : 'Alguien contestó o el comprador volvió a escribir.';
    }

    /** Todo lo que el bot mandó solo hoy (hora de Argentina), con la respuesta fuera de horario. */
    private function enviadasHoy(): int
    {
        $hoy = CarbonImmutable::now((string) config('app.display_timezone'))->startOfDay()->utc();

        return S::where('automatica', S::AUTO_ENVIADA)->where('automatica_en', '>=', $hoy)->count()
            + S::where('fuera_horario', S::FH_ENVIADA)->where('fuera_horario_en', '>=', $hoy)->count();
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
