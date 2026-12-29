<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibreSugerencia;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gestiones pendientes que dejan los mensajes (spec 126, FR-015…FR-021, research R5).
 * No toca la venta: la relación se calcula por la orden o el pack de Mercado Libre,
 * porque la venta puede crearse después del mensaje.
 */
class GestionesMercadoLibre
{
    /**
     * Deja abierta la gestión, o agrega el pedido a la que ya estaba abierta.
     *
     * @param  list<int>  $reemplazadas  sugerencias anteriores de la misma tanda: si una de ellas
     *                                   abrió la gestión, se reescribe en lugar de repetir el texto
     */
    public function abrir(MercadoLibreSugerencia $sugerencia, string $tipo, string $detalle, array $reemplazadas = []): MercadoLibreGestion
    {
        return DB::transaction(function () use ($sugerencia, $tipo, $detalle, $reemplazadas) {
            $conversacion = $this->bloquear($sugerencia->ml_conversacion_id);
            $abierta = $conversacion->gestiones()->abiertas()->where('tipo', $tipo)->first();

            if (! $abierta) {
                return $conversacion->gestiones()->create([
                    'ml_sugerencia_id' => $sugerencia->id, 'tipo' => $tipo, 'detalle' => $detalle,
                    'estado' => MercadoLibreGestion::ABIERTA,
                ]);
            }

            if ($abierta->ml_sugerencia_id && in_array($abierta->ml_sugerencia_id, $reemplazadas, true)) {
                $abierta->update(['ml_sugerencia_id' => $sugerencia->id, 'detalle' => $detalle]);
            } elseif (! str_contains($abierta->detalle, $detalle)) {
                $abierta->update(['detalle' => $abierta->detalle."\n\n".now()->local()->format('d/m/Y H:i').' — '.$detalle]);
            }

            return $abierta;
        });
    }

    /** Resuelta, o abierta de nuevo. @throws DomainException con el motivo, en español */
    public function cambiarEstado(MercadoLibreGestion $gestion, string $estado, int $usuarioId): MercadoLibreGestion
    {
        return DB::transaction(function () use ($gestion, $estado, $usuarioId) {
            $conversacion = $this->bloquear($gestion->ml_conversacion_id);
            $gestion->refresh();

            if ($gestion->estado === MercadoLibreGestion::DESCARTADA) {
                throw new DomainException('Esta gestión se descartó, no se puede cambiar.');
            }

            if ($estado === $gestion->estado) {
                return $gestion;
            }

            if ($estado === MercadoLibreGestion::ABIERTA
                && $conversacion->gestiones()->abiertas()->where('tipo', $gestion->tipo)->exists()) {
                throw new DomainException('Ya hay otra gestión abierta de este tipo en la conversación.');
            }

            $resuelta = $estado === MercadoLibreGestion::RESUELTA;
            $gestion->update([
                'estado' => $estado,
                'cerrada_por' => $resuelta ? $usuarioId : null,
                'cerrada_en' => $resuelta ? now() : null,
            ]);
            $conversacion->touch();

            return $gestion;
        });
    }

    /**
     * Cierra, junto con la conversación, lo que la persona dio por hecho.
     *
     * @param  list<int>  $ids
     */
    public function resolverCon(MercadoLibreConversacion $conversacion, array $ids, int $usuarioId, CarbonInterface $momento): int
    {
        return $conversacion->gestiones()->abiertas()->whereKey($ids)->update([
            'estado' => MercadoLibreGestion::RESUELTA, 'cerrada_por' => $usuarioId, 'cerrada_en' => $momento,
        ]);
    }

    /** Deshace lo anterior: vuelve a abrir sólo lo que se cerró en ese mismo momento. */
    public function reabrirCon(MercadoLibreConversacion $conversacion, ?CarbonInterface $momento): void
    {
        if (! $momento) {
            return;
        }

        $conversacion->gestiones()->where('estado', MercadoLibreGestion::RESUELTA)->where('cerrada_en', $momento)
            ->whereNotIn('tipo', $conversacion->gestiones()->abiertas()->pluck('tipo'))
            ->update(['estado' => MercadoLibreGestion::ABIERTA, 'cerrada_por' => null, 'cerrada_en' => null]);
    }

    /** "No corresponde": sólo la gestión abierta que creó esa sugerencia (FR-021). */
    public function descartarDe(MercadoLibreSugerencia $sugerencia, int $usuarioId): void
    {
        MercadoLibreGestion::abiertas()->when($sugerencia->esPosterior(),
            // La trajo la factura aprobada, no un mensaje: cierra el pedido de factura de la conversación.
            fn ($q) => $q->where('ml_conversacion_id', $sugerencia->ml_conversacion_id)->where('tipo', 'factura'),
            fn ($q) => $q->where('ml_sugerencia_id', $sugerencia->id)
        )->update([
            'estado' => MercadoLibreGestion::DESCARTADA, 'cerrada_por' => $usuarioId, 'cerrada_en' => now(),
        ]);
    }

    /** La factura ya salió: el pedido quedó cumplido (spec 127, FR-011). */
    public function facturaEnviada(MercadoLibreConversacion $conversacion, ?int $usuarioId): void
    {
        $conversacion->gestiones()->abiertas()->where('tipo', 'factura')->update([
            'estado' => MercadoLibreGestion::RESUELTA, 'cerrada_por' => $usuarioId, 'cerrada_en' => now(),
        ]);
    }

    /**
     * Gestiones abiertas por id de venta. Son pocas: se leen todas con una cantidad fija de
     * consultas, para no consultar por cada fila del listado de Ventas.
     *
     * @return array<int, Collection<int, MercadoLibreGestion>>
     */
    public function abiertasPorVenta(): array
    {
        // Prefijo "p": un pack numérico como clave de arreglo pasaría a entero.
        $porPack = MercadoLibreGestion::abiertas()->with('conversacion:id,pack_id_ml')->orderBy('created_at')->get()
            ->filter(fn ($g) => $g->conversacion?->pack_id_ml)
            ->groupBy(fn ($g) => 'p'.$g->conversacion->pack_id_ml);

        if ($porPack->isEmpty()) {
            return [];
        }

        $packs = $porPack->keys()->map(fn ($k) => substr($k, 1))->all();
        $porVenta = [];

        MercadoLibreOrden::query()
            ->whereNotNull('venta_id')
            ->where(fn ($q) => $q->whereIn('ml_order_id', $packs)->orWhereIn('ml_pack_id', $packs))
            ->get(['id', 'ml_order_id', 'ml_pack_id', 'venta_id'])
            ->each(function (MercadoLibreOrden $o) use (&$porVenta, $porPack) {
                $porVenta[$o->venta_id] = ($porVenta[$o->venta_id] ?? collect())
                    ->concat($porPack['p'.$o->ml_order_id] ?? [])
                    ->concat($o->ml_pack_id ? ($porPack['p'.$o->ml_pack_id] ?? []) : [])
                    ->unique('id')->values();
            });

        return $porVenta;
    }

    private function bloquear(int $conversacionId): MercadoLibreConversacion
    {
        return MercadoLibreConversacion::whereKey($conversacionId)->lockForUpdate()->firstOrFail();
    }
}
