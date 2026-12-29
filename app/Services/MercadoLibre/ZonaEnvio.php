<?php

namespace App\Services\MercadoLibre;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreOrden;
use Illuminate\Support\Facades\Cache;

/**
 * Spec 136 (FR-013/014, research R2) — zona del envío de una venta: Flex (`self_service`, la cadetería de Pompei) o
 * Mercado Envíos. Se lee una vez de `GET /shipments/{id}` y queda guardada en la venta; si Mercado Libre falla no se
 * guarda nada y no se vuelve a preguntar por esa venta durante una hora.
 */
class ZonaEnvio
{
    private const ESPERA_SI_FALLA_SEGUNDOS = 3600;

    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /** @return array{clave: string, texto: ?string} */
    public function de(?MercadoLibreOrden $orden): array
    {
        if (! $orden) {
            return self::armar('desconocida', null);
        }

        if (! $orden->envio_logistica) {
            $this->leer($orden);
        }

        return self::armar($orden->zona(), $orden);
    }

    /** Para un carrito con zonas distintas no hay una sola zona: desconocida. @return array{clave: string, texto: ?string} */
    public function deConversacion(MercadoLibreConversacion $conversacion): array
    {
        $ordenes = $conversacion->ordenesDelPack();

        if ($ordenes->isEmpty()) {
            return self::armar('desconocida', null);
        }

        $zonas = $ordenes->map(fn (MercadoLibreOrden $o) => $this->de($o))->unique('clave');

        return $zonas->count() === 1 ? $zonas->first() : self::armar('desconocida', null);
    }

    /** "Don Bosco · Flex" / "Córdoba · Mercado Envíos". @return array{clave: string, texto: ?string} */
    public static function armar(string $clave, ?MercadoLibreOrden $orden): array
    {
        $texto = match ($clave) {
            'flex' => trim(($orden?->envio_localidad ?: $orden?->envio_provincia ?: '').' · Flex', ' ·'),
            'mercado_envios' => trim(($orden?->envio_provincia ?: $orden?->envio_localidad ?: '').' · Mercado Envíos', ' ·'),
            default => null,
        };

        return ['clave' => $clave, 'texto' => $texto];
    }

    private function leer(MercadoLibreOrden $orden): void
    {
        $envio = $orden->payload['shipping']['id'] ?? null;
        $clave = "ml:zona_envio:fallo:{$orden->id}";

        if (! $envio || Cache::has($clave)) {
            return;
        }

        $r = $this->cliente->obtener('logistica_envio', "/shipments/{$envio}");

        if ($r->fallo() || empty($r->datos['logistic_type'])) {
            Cache::put($clave, true, self::ESPERA_SI_FALLA_SEGUNDOS);

            return;
        }

        $direccion = $r->datos['receiver_address'] ?? [];
        $orden->forceFill([
            'envio_logistica' => mb_substr((string) $r->datos['logistic_type'], 0, 30),
            'envio_provincia' => isset($direccion['state']['name']) ? mb_substr((string) $direccion['state']['name'], 0, 80) : null,
            'envio_localidad' => isset($direccion['city']['name']) ? mb_substr((string) $direccion['city']['name'], 0, 120) : null,
            'envio_leido_en' => now(),
        ])->save();
    }
}
