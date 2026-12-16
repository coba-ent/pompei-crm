<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Venta;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\Whatsapp\TelefonosCliente;

/**
 * Arma el panel lateral de la bandeja (spec 124, contracts/bandeja-api.md): la venta asociada a un
 * mensaje post-venta, el producto de una pregunta o lo que se compró. Salvo las compras, que el CRM no
 * tiene, sólo lee datos ya guardados; el estado
 * del envío en ML se consulta aparte (`envios()`) para no demorar el panel (R6).
 */
class ContextoConversacion
{
    private const COMPRAS_ANTERIORES = 10;

    private const ESTADOS_ENVIO = [
        'pending' => 'Pendiente', 'handling' => 'En preparación', 'ready_to_ship' => 'Listo para despachar',
        'shipped' => 'En camino', 'delivered' => 'Entregado', 'not_delivered' => 'No entregado',
        'cancelled' => 'Cancelado', 'returned' => 'Devuelto',
    ];

    private const ESTADOS_ORDEN = [
        'confirmed' => 'Confirmada', 'payment_required' => 'Pago pendiente', 'payment_in_process' => 'Pago en proceso',
        'partially_paid' => 'Pago parcial', 'paid' => 'Pagada', 'partially_refunded' => 'Reintegro parcial',
        'pending_cancel' => 'Cancelación pendiente', 'cancelled' => 'Cancelada', 'invalid' => 'Inválida',
    ];

    private const ESTADOS_COBRO = ['cobrada' => 'Cobrada', 'parcial' => 'Cobro parcial', 'sin_cobrar' => 'Sin cobrar'];

    private const ESTADOS_ARCA = ['aprobado' => 'Autorizado', 'pendiente' => 'Pendiente', 'rechazado' => 'Rechazado', 'sin_enviar' => 'Sin enviar'];

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly RecepcionMensajeMercadoLibre $recepcion,
        private readonly TelefonosCliente $telefonos,
    ) {}

    /** @return array<string, mixed> */
    public function armar(MercadoLibreConversacion $conversacion): array
    {
        return match ($conversacion->tipo) {
            'pregunta' => $this->paraPregunta($conversacion),
            MercadoLibreConversacion::COMPRA => $this->paraCompra($conversacion),
            default => $this->paraPostVenta($conversacion),
        };
    }

    /** @return array<string, mixed> */
    public function paraPostVenta(MercadoLibreConversacion $conversacion): array
    {
        // Si la orden apareció después del mensaje, el vínculo se completa al abrir el panel.
        $this->recepcion->completarDatosDeOrden($conversacion);

        $ordenes = $conversacion->ordenesDelPack();

        if ($ordenes->isEmpty() && $conversacion->orden) {
            $ordenes = collect([$conversacion->orden]);
        }

        $ordenes->load([
            'items',
            'venta.cliente', 'venta.vendedor', 'venta.items', 'venta.comprobanteFiscal',
            'venta.remitos.transportista',
        ]);

        return [
            'ok' => true,
            'tipo' => 'post_venta',
            'pack_id' => $conversacion->pack_id_ml,
            'sincronizada' => $ordenes->isNotEmpty(),
            'ordenes' => $ordenes->map(fn (MercadoLibreOrden $o) => $this->orden($o))->values()->all(),
        ];
    }

    /**
     * Lo que el negocio compró. No está en el CRM (sólo se sincronizan las ventas): se pide a ML.
     *
     * @return array<string, mixed>
     */
    public function paraCompra(MercadoLibreConversacion $conversacion): array
    {
        return [
            'ok' => true,
            'tipo' => MercadoLibreConversacion::COMPRA,
            'ordenes' => array_map(fn (array $o) => [
                'ml_order_id' => (string) ($o['id'] ?? ''),
                'estado_ml' => self::ESTADOS_ORDEN[$o['status'] ?? ''] ?? ($o['status'] ?? null),
                'fecha' => $o['date_created'] ?? null,
                'vendedor' => $conversacion->comprador_nickname ?: $conversacion->comprador_ml_id,
                'total' => (float) ($o['total_amount'] ?? 0),
                'items' => array_map(fn (array $i) => [
                    'descripcion' => (string) ($i['item']['title'] ?? ''),
                    'cantidad' => (float) ($i['quantity'] ?? 0),
                    'precio_unitario' => (float) ($i['unit_price'] ?? 0),
                    'subtotal' => round((float) ($i['unit_price'] ?? 0) * (float) ($i['quantity'] ?? 0), 2),
                ], $o['order_items'] ?? []),
                'envio_id' => $o['shipping']['id'] ?? null,
            ], $this->ordenesDeCompra($conversacion)),
        ];
    }

    /**
     * El pack de una compra de un solo producto es la orden misma; el de un carrito no se puede abrir
     * como comprador (403), así que se busca entre las últimas compras de la cuenta.
     *
     * @return list<array<string, mixed>>
     */
    private function ordenesDeCompra(MercadoLibreConversacion $conversacion): array
    {
        $pack = (string) $conversacion->pack_id_ml;
        $orden = $this->cliente->obtener('mensajeria_compra', "/orders/{$pack}");

        if ($orden->exito && is_array($orden->datos)) {
            return [$orden->datos];
        }

        $compras = $this->cliente->obtener('mensajeria_compra', '/orders/search', [
            'buyer' => (string) MercadoLibreCuenta::conectada()->value('ml_user_id'), 'sort' => 'date_desc', 'limit' => 50,
        ]);

        return array_values(array_filter($compras->exito ? ($compras->datos['results'] ?? []) : [],
            fn ($o) => (string) ($o['pack_id'] ?? '') === $pack));
    }

    /** @return array<string, mixed> */
    public function paraPregunta(MercadoLibreConversacion $conversacion): array
    {
        $publicacion = $conversacion->publicacionProducto()->with('producto')->first();
        $itemId = (string) ($conversacion->publicacion_id_ml ?? '');

        $producto = $publicacion?->producto;

        return [
            'ok' => true,
            'tipo' => 'pregunta',
            'publicacion' => [
                'ml_item_id' => $itemId,
                'url' => $this->urlPublicacion($itemId),
                'titulo' => $publicacion?->titulo_ml,
                'precio_publicado' => $publicacion?->precio_publicado !== null ? (float) $publicacion->precio_publicado : null,
                'tipo' => $publicacion ? (MercadoLibrePublicacionProducto::ETIQUETAS_TIPO[$publicacion->listing_type_id] ?? null) : null,
                'logistica' => $publicacion ? (MercadoLibrePublicacionProducto::ETIQUETAS_LOGISTICA[$publicacion->logistic_type] ?? null) : null,
                'vinculada' => (bool) $producto,
            ],
            'producto' => $producto ? [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'codigo' => $producto->codigo,
                'precio_venta' => $producto->precio_venta !== null ? (float) $producto->precio_venta : null,
                'stock_total' => $producto->stockTotal(),
            ] : null,
            'compras_anteriores' => $this->comprasAnteriores((string) $conversacion->comprador_ml_id),
        ];
    }

    /**
     * Estado de cada envío en ML (`GET /shipments/{id}`). Una falla afecta sólo a ese envío.
     *
     * @return array<string, mixed>
     */
    public function envios(MercadoLibreConversacion $conversacion): array
    {
        $ordenes = match ($conversacion->tipo) {
            'post_venta' => $conversacion->ordenesDelPack()->map(fn ($o) => [$o->ml_order_id, $o->payload['shipping']['id'] ?? null]),
            MercadoLibreConversacion::COMPRA => array_map(fn ($o) => [(string) $o['id'], $o['shipping']['id'] ?? null], $this->ordenesDeCompra($conversacion)),
            default => [],
        };
        $vistos = [];
        $envios = [];

        foreach ($ordenes as [$ordenId, $envioId]) {
            if (! $envioId || isset($vistos[$envioId])) {
                continue; // Las órdenes de un carrito suelen compartir el mismo envío.
            }
            $vistos[$envioId] = true;

            $respuesta = $this->cliente->obtener('logistica_envio', "/shipments/{$envioId}");

            if ($respuesta->fallo() || ! is_array($respuesta->datos)) {
                $envios[] = [
                    'ml_order_id' => $ordenId,
                    'envio_id' => $envioId,
                    'error' => 'No se pudo consultar el estado del envío en Mercado Libre',
                ];

                continue;
            }

            $d = $respuesta->datos;
            $estado = (string) ($d['status'] ?? '');

            $envios[] = [
                'ml_order_id' => $ordenId,
                'envio_id' => $envioId,
                'estado' => self::ESTADOS_ENVIO[$estado] ?? ($estado !== '' ? $estado : null),
                'subestado' => isset($d['substatus']) && $d['substatus'] ? str_replace('_', ' ', (string) $d['substatus']) : null,
                'seguimiento' => $d['tracking_number'] ?? null,
                // Valores crudos de ML, para el bot (spec 126).
                'estado_ml' => $estado !== '' ? $estado : null,
                'logistica_ml' => $d['logistic_type'] ?? null,
                'logistica' => MercadoLibrePublicacionProducto::ETIQUETAS_LOGISTICA[$d['logistic_type'] ?? ''] ?? ($d['logistic_type'] ?? null),
                'fecha_entregado' => $d['status_history']['date_delivered'] ?? null,
            ];
        }

        return ['ok' => true, 'envios' => $envios];
    }

    /** @return array<string, mixed> */
    private function orden(MercadoLibreOrden $orden): array
    {
        $comprador = trim((string) $orden->comprador_nombre);
        $apodo = trim((string) $orden->comprador_apodo);

        return [
            'ml_order_id' => $orden->ml_order_id,
            'estado_ml' => self::ESTADOS_ORDEN[$orden->estado_ml] ?? $orden->estado_ml,
            'fecha' => $orden->fecha_creada?->toJSON(),
            'total' => (float) $orden->total,
            'en_mediacion' => (bool) $orden->en_mediacion,
            'alerta_fraude' => (bool) $orden->tiene_alerta_fraude,
            'comprador' => $comprador === '' ? ($apodo ?: null) : $comprador.($apodo !== '' && $apodo !== $comprador ? " ({$apodo})" : ''),
            'items' => $orden->items->map(fn ($i) => [
                'descripcion' => $i->titulo,
                'cantidad' => (float) $i->cantidad,
                'precio_unitario' => (float) $i->precio_unitario,
                'subtotal' => round((float) $i->precio_unitario * (float) $i->cantidad, 2),
            ])->values()->all(),
            'venta' => $orden->venta ? $this->venta($orden->venta) : null,
            'envio_id' => $orden->payload['shipping']['id'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function venta(Venta $venta): array
    {
        $cliente = $venta->cliente;
        $comprobante = $venta->comprobanteFiscal;
        $cobrado = $venta->cobrado();
        $whatsapp = $cliente ? $this->telefonos->enlaceChat($cliente) : null;

        return [
            'id' => $venta->id,
            'url' => route('ventas.show', $venta),
            'comprobante' => trim(($venta->tipo_comprobante ?? '').' '.($venta->nro_comprobante ?? '')) ?: null,
            'fecha' => $venta->fecha_emision?->toDateString(),
            'vendedor' => $venta->vendedor?->nombre,
            'cliente' => $cliente ? [
                'nombre' => $cliente->razon_social ?: $cliente->nombre,
                'documento' => $cliente->cuit ? trim(($cliente->tipo_documento ?? '').' '.$cliente->cuit) : null,
                'telefono' => $cliente->telefono_celular ?: $cliente->telefono,
                'email' => $cliente->email,
                'whatsapp_url' => $whatsapp['url'] ?? null,
            ] : null,
            // Precio unitario final (con IVA y bonificación), derivado del subtotal de la línea: el
            // `precio_unitario` guardado es neto y no cierra contra el subtotal que se muestra al lado.
            'items' => $venta->items->map(function ($i) {
                $subtotal = (float) ($i->subtotal_con_iva ?? $i->subtotal);
                $cantidad = (float) $i->cantidad;

                return [
                    'descripcion' => $i->descripcion,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $cantidad > 0 ? round($subtotal / $cantidad, 2) : (float) $i->precio_unitario,
                    'subtotal' => $subtotal,
                ];
            })->values()->all(),
            'total' => (float) $venta->total,
            'cobrado' => $cobrado,
            'saldo' => max(0, round($venta->aCobrar(), 2)),
            'estado_cobro' => self::ESTADOS_COBRO[$venta->estadoCobro()] ?? $venta->estadoCobro(),
            'comprobante_fiscal' => $comprobante ? [
                'tipo' => 'Factura '.($venta->tipo_comprobante ?? ''),
                'numero' => $comprobante->numero,
                'estado_arca' => self::ESTADOS_ARCA[$comprobante->estado] ?? $comprobante->estado,
            ] : null,
            'remitos' => $venta->remitos->map(fn ($r) => [
                'numero' => $r->nro_remito,
                'fecha' => $r->fecha?->toDateString(),
                'transportista' => $r->transportista?->nombre,
            ])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function comprasAnteriores(string $compradorMlId): array
    {
        if ($compradorMlId === '') {
            return [];
        }

        return MercadoLibreOrden::query()
            ->where('comprador_ml_id', $compradorMlId)
            ->orderByDesc('fecha_creada')
            ->limit(self::COMPRAS_ANTERIORES)
            ->get(['id', 'ml_order_id', 'fecha_creada', 'total', 'venta_id'])
            ->map(fn (MercadoLibreOrden $o) => [
                'fecha' => $o->fecha_creada?->toDateString(),
                'ml_order_id' => $o->ml_order_id,
                'total' => (float) $o->total,
                'venta_id' => $o->venta_id,
                'venta_url' => $o->venta_id ? route('ventas.show', $o->venta_id) : null,
            ])->values()->all();
    }

    private function urlPublicacion(string $itemId): ?string
    {
        if (! preg_match('/^([A-Z]{3})(\d+)$/', $itemId, $m)) {
            return null;
        }

        return "https://articulo.mercadolibre.com.ar/{$m[1]}-{$m[2]}";
    }
}
