<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomatica;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Facturas pedidas que se aprobaron después (spec 127, research R5): revisa las gestiones abiertas y
 * deja la sugerencia con la factura. No consulta a la IA ni a Mercado Libre; envía sólo con el modo
 * Automático (spec 132), por `RespuestaAutomatica`.
 */
class SugerenciasDeFactura
{
    public function __construct(
        private readonly FacturasDeLaCompra $facturas,
        private readonly SugeridorMercadoLibre $sugeridor,
    ) {}

    /** @return array{revisadas: int, creadas: int, errores: int} */
    public function revisar(): array
    {
        $r = ['revisadas' => 0, 'creadas' => 0, 'errores' => 0];

        if (! MercadoLibreBotConfiguracion::actual()->activo) {
            return $r;
        }

        foreach (MercadoLibreGestion::abiertas()->where('tipo', 'factura')->orderBy('id')->get() as $gestion) {
            $r['revisadas']++;

            try {
                $r['creadas'] += (int) $this->ofrecer($gestion);
            } catch (Throwable $e) {
                // Una que falla no puede frenar a las demás. Sólo la clase: FR-023.
                $r['errores']++;
                Log::warning('[bot-ml] no se pudo ofrecer una factura', ['gestion' => $gestion->id, 'error' => class_basename($e)]);
            }
        }

        return $r;
    }

    /** Por qué no hay factura para ofrecer en esta gestión, o null (FR-024). */
    public function motivo(MercadoLibreGestion $gestion): ?string
    {
        if ($gestion->tipo !== 'factura' || $gestion->estado !== MercadoLibreGestion::ABIERTA) {
            return null;
        }

        $r = $this->facturas->para($gestion->conversacion);

        return match (true) {
            ! $r->ok() => $r->texto,
            $this->yaEnviada($gestion->conversacion, $r) => 'Ya se le mandó la factura y la volvió a pedir.',
            $this->yaAdjuntado($gestion) => 'Ya se mandó un adjunto después del pedido: si era la factura, marcala resuelta.',
            default => null,
        };
    }

    private function ofrecer(MercadoLibreGestion $gestion): bool
    {
        return DB::transaction(function () use ($gestion) {
            $conversacion = MercadoLibreConversacion::whereKey($gestion->ml_conversacion_id)->lockForUpdate()->firstOrFail();

            if ($gestion->refresh()->estado !== MercadoLibreGestion::ABIERTA) {
                return false;
            }

            $r = $this->facturas->para($conversacion);

            if (! $r->ok() || $this->yaEnviada($conversacion, $r) || $this->yaAdjuntado($gestion) || $this->yaOfrecida($conversacion, $r)) {
                return false;
            }

            // Todavía sin contestar: la reemplaza y es la primera respuesta, no una posterior (FR-016).
            $sinUsar = $conversacion->sugerencias()->vigentes()->where('caso', 'factura')
                ->where('estado', '!=', MercadoLibreSugerencia::GENERANDO)->orderByDesc('id')->get();
            $primera = $sinUsar->firstWhere('origen', MercadoLibreSugerencia::DE_MENSAJE);
            $mensajeId = $primera?->ml_mensaje_id
                ?? $conversacion->mensajes()->where('origen', 'comprador')->reorder('enviado_en', 'desc')->orderByDesc('id')->value('id');

            if (! $mensajeId) {
                return false;
            }

            MercadoLibreSugerencia::whereKey($sinUsar->modelKeys())->update(['reemplazada_en' => now()]);

            $nueva = $conversacion->sugerencias()->create([
                'ml_mensaje_id' => $mensajeId,
                'origen' => $primera ? MercadoLibreSugerencia::DE_MENSAJE : MercadoLibreSugerencia::DE_FACTURA,
                'estado' => MercadoLibreSugerencia::LISTA, 'modo' => Decision::AUTOMATICO, 'caso' => 'factura',
                'motivo' => 'la factura pedida ya está aprobada', 'confianza' => $primera?->confianza, 'pedida_por' => $primera?->pedida_por,
                'texto_sugerido' => $this->sugeridor->textoConFactura($r), 'adjuntos' => $r->ids(), 'generada_en' => now(),
            ]);

            // "No corresponde" sobre la nueva tiene que cerrar la misma gestión que cerraba la anterior.
            if ($primera && $sinUsar->contains('id', $gestion->ml_sugerencia_id)) {
                $gestion->update(['ml_sugerencia_id' => $nueva->id]);
            }

            $conversacion->touch();

            // Spec 132: con el modo Automático la factura sale sola, después del commit.
            DB::afterCommit(function () use ($nueva) {
                try {
                    app(RespuestaAutomatica::class)->programar($nueva);
                } catch (Throwable $e) {
                    Log::warning('[bot-ml] no se pudo programar la respuesta automática', ['sugerencia' => $nueva->id, 'error' => class_basename($e)]);
                }
            });

            return true;
        });
    }

    private function yaEnviada(MercadoLibreConversacion $conversacion, ResultadoFacturas $r): bool
    {
        return array_diff($r->ids(), $this->facturas->enviadas($conversacion)) === [];
    }

    /** A la vista o descartada por una persona con esas mismas facturas. */
    private function yaOfrecida(MercadoLibreConversacion $conversacion, ResultadoFacturas $r): bool
    {
        $mismas = fn (MercadoLibreSugerencia $s) => $s->idsAdjuntos() === $r->ids();

        return $conversacion->sugerencias()->vigentes()->whereNotNull('adjuntos')->get()->contains($mismas)
            || $conversacion->sugerencias()->whereNotNull('descartada_en')->whereNotNull('adjuntos')->get()->contains($mismas);
    }

    /** El negocio mandó un archivo después del pedido, casi seguro la factura desde la app de ML. */
    private function yaAdjuntado(MercadoLibreGestion $gestion): bool
    {
        $pedido = MercadoLibreSugerencia::with('mensaje')->find($gestion->ml_sugerencia_id)?->mensaje?->enviado_en ?? $gestion->created_at;

        return $gestion->conversacion->mensajes()->where('origen', 'negocio')->where('enviado_en', '>=', $pedido)
            ->where(fn ($q) => $q->whereNotNull('adjuntos')->orWhere('texto', 'like', '%'.trim(RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO).'%'))
            ->exists();
    }
}
