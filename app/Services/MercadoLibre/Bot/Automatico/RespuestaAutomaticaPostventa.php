<?php

namespace App\Services\MercadoLibre\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomaticaPostventa;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Mensajeria\EnvioRespuestaMercadoLibre;
use App\Services\MercadoLibre\Mensajeria\RelectorConversaciones;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Respuesta automática de post-venta (spec 135): con el interruptor general y el del caso prendidos, la
 * sugerencia lista del bot se manda sola apenas está, después de volver a leer la conversación en Mercado
 * Libre y de comprobar todo de nuevo (FR-005). Un mensaje en Mercado Libre no se puede borrar: ante
 * cualquier duda, no sale y queda como sugerencia con el motivo.
 */
class RespuestaAutomaticaPostventa
{
    public function __construct(
        private CatalogoCasos $catalogo,
        private RelectorConversaciones $relector,
        private EnvioRespuestaMercadoLibre $envio,
    ) {}

    /** Qué puede salir solo (research D2): post-venta de un caso atendible, lista, del bot y segura. */
    public function saleSola(S $s): bool
    {
        $conversacion = $s->conversacion;

        if ($conversacion === null || $conversacion->esCompra() || $conversacion->tipo === 'pregunta') {
            return false;
        }

        if ($s->caso === null || $s->caso === S::PREGUNTA || ! $this->catalogo->existe($s->caso) || $this->catalogo->modo($s->caso) === 'persona') {
            return false;
        }

        // La factura aprobada después no pasa por la IA: no tiene confianza propia.
        $segura = $s->esPosterior() || (float) $s->confianza >= (float) config('bot_mensajeria.ia.umbral_confianza', 0.8);

        return $segura && $s->estado === S::LISTA && filled($s->texto_sugerido)
            && $s->pedida_por === null && $s->reemplazada_en === null && $s->descartada_en === null;
    }

    /** Al nacer la sugerencia: sólo con el general y el caso ya prendidos (lo anterior no sale solo). */
    public function programar(S $s): void
    {
        $s->loadMissing('conversacion');
        $configuracion = MercadoLibreBotConfiguracion::actual();

        if (! $configuracion->postventaAutomatica() || $s->automatica !== null || ! $this->saleSola($s)
            || ! $configuracion->casoAutomatico((string) $s->caso) || $this->motivoCorte($configuracion, $s) !== null) {
            return;
        }

        $s->update(['automatica' => S::AUTO_PROGRAMADA, 'automatica_en' => now(), 'automatica_detalle' => null]);

        EnviarRespuestaAutomaticaPostventa::dispatch($s->id)->afterCommit();
    }

    /** Justo antes de enviar: vuelve a comprobar todo y anota el resultado. */
    public function resolver(S $s): void
    {
        $s->refresh()->load(['conversacion', 'mensaje']);

        if ($s->automatica !== S::AUTO_PROGRAMADA) {
            return; // ya se resolvió: una sola vez por sugerencia
        }

        $configuracion = MercadoLibreBotConfiguracion::actual();

        if (! $configuracion->postventaAutomatica()) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'La post-venta automática ya no estaba prendida.');

            return;
        }

        if (! $configuracion->casoAutomatico((string) $s->caso)) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, 'El caso ya no estaba prendido para salir solo.');

            return;
        }

        if ($motivo = $this->motivoCorte($configuracion, $s)) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, $motivo);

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

        // Lo que el negocio contestó desde la app de Mercado Libre no llega por aviso (research D3).
        if (! $this->relector->releerUna($conversacion)) {
            $this->marcar($s, S::AUTO_FALLIDA, 'No se pudo leer la conversación en Mercado Libre.');

            return;
        }

        if ($motivo = $this->motivoConversacion($s->refresh())) {
            $this->marcar($s, S::AUTO_NO_HIZO_FALTA, $motivo);

            return;
        }

        if ($this->enviadasHoy() >= (int) config('bot_mensajeria.postventa.automaticas.tope_por_dia', 50)) {
            $this->marcar($s, S::AUTO_TOPE, 'Se alcanzó el tope de respuestas automáticas de post-venta del día.');

            return;
        }

        $resultado = $this->envio->enviar($conversacion->fresh(), (string) $s->texto_sugerido, null, $s->id, $s->idsAdjuntos() !== [], true);

        if ($resultado['ok']) {
            $this->marcar($s, S::AUTO_ENVIADA);

            return;
        }

        $this->marcar($s, S::AUTO_FALLIDA, mb_substr((string) ($resultado['message'] ?? 'Mercado Libre rechazó el envío.'), 0, 255));
        Log::warning('[bot-ml] no salió una respuesta automática de post-venta', ['sugerencia' => $s->id, 'status' => $resultado['status'] ?? null]);
    }

    /** Las respuestas automáticas de post-venta que salieron hoy (desde las 00:00 de Argentina). */
    public function enviadasHoy(): int
    {
        $hoy = CarbonImmutable::now((string) config('app.display_timezone'))->startOfDay()->utc();

        return S::where('caso', '!=', S::PREGUNTA)->where('automatica', S::AUTO_ENVIADA)->where('automatica_en', '>=', $hoy)->count();
    }

    /** Nació antes de prender el general o el caso (FR-004). */
    private function motivoCorte(MercadoLibreBotConfiguracion $configuracion, S $s): ?string
    {
        $desdeCaso = $configuracion->casoAutomaticoDesde((string) $s->caso);

        return match (true) {
            $s->created_at === null => null,
            $configuracion->postventa_automatica_en !== null && $s->created_at->lt($configuracion->postventa_automatica_en) => 'Llegó antes de prender la post-venta automática.',
            $desdeCaso !== null && $s->created_at->lt($desdeCaso) => 'Llegó antes de prender el caso.',
            default => null,
        };
    }

    /** Después de releer: nadie contestó y el comprador no volvió a escribir (o, para la factura posterior, sigue pedida). */
    private function motivoConversacion(S $s): ?string
    {
        $conversacion = $s->conversacion;

        if ($s->esPosterior()) {
            $pedida = $conversacion->gestiones()->abiertas()->where('tipo', 'factura')->exists();
            $contestaron = $conversacion->mensajes()->where('origen', 'negocio')->where('enviado_en', '>=', $s->created_at)->exists();

            return match (true) {
                ! $pedida => 'La factura ya no figura pedida.',
                $contestaron => 'Alguien escribió en la conversación después de que se aprobó la factura.',
                default => null,
            };
        }

        $ultimo = $conversacion->mensajes()->reorder('enviado_en', 'desc')->orderByDesc('id')->first();

        return ! $ultimo || $ultimo->origen !== 'comprador' || (int) $ultimo->id !== (int) $s->ml_mensaje_id
            ? 'Alguien contestó o el comprador volvió a escribir.'
            : null;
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
