<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Deposito;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreOrdenItem;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use App\Models\Stock;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 124, US2/US3: panel lateral con la venta asociada o el producto, y estado del envío. */
class ContextoConversacionTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    private function postVenta(string $pack = '555000111', ?int $ordenId = null): MercadoLibreConversacion
    {
        return MercadoLibreConversacion::create([
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => $pack,
            'ml_orden_id' => $ordenId, 'estado' => 'pendiente',
        ]);
    }

    /** Compra que hizo el negocio: no está en el CRM, se pide a ML. Con carrito, la orden no es el pack. */
    public function test_una_compra_muestra_lo_comprado_y_su_envio(): void
    {
        $orden = fn (int $id, ?int $pack) => ['id' => $id, 'pack_id' => $pack, 'status' => 'paid', 'date_created' => '2026-12-16T14:14:24.000-04:00',
            'total_amount' => 2000, 'order_items' => [['item' => ['title' => 'Desagüe lineal'], 'quantity' => 2, 'unit_price' => 1000]],
            'shipping' => ['id' => 99]];
        Http::fake([
            'api.mercadolibre.com/orders/search*' => Http::response(['results' => [$orden(5, 700), $orden(6, 800)]]),
            'api.mercadolibre.com/orders/600' => Http::response($orden(600, null)),
            'api.mercadolibre.com/orders/700' => Http::response(['message' => 'Order do not exists'], 404),
            'api.mercadolibre.com/shipments/99' => Http::response(['status' => 'shipped', 'tracking_number' => 'MEL99']),
        ]);

        foreach (['600' => '600', '700' => '5'] as $pack => $numero) {
            $c = MercadoLibreConversacion::create(['tipo' => 'compra', 'comprador_ml_id' => '777', 'comprador_nickname' => 'PROVEEDOR SA',
                'pack_id_ml' => (string) $pack, 'estado' => 'pendiente']);

            $this->getJson("/mensajeria/{$c->id}/contexto")->assertOk()->assertJsonCount(1, 'ordenes')
                ->assertJsonPath('tipo', 'compra')->assertJsonPath('ordenes.0.ml_order_id', $numero)
                ->assertJsonPath('ordenes.0.vendedor', 'PROVEEDOR SA')->assertJsonPath('ordenes.0.items.0.subtotal', 2000)
                ->assertJsonPath('ordenes.0.estado_ml', 'Pagada');
            $this->getJson("/mensajeria/{$c->id}/envio")->assertOk()->assertJsonPath('envios.0.estado', 'En camino');
        }
    }

    public function test_post_venta_con_venta_muestra_todo_lo_de_la_venta(): void
    {
        $cliente = Cliente::factory()->create([
            'nombre' => 'Juan Pérez', 'email' => 'juan@example.com', 'telefono_celular' => '1155556666',
            'cuit' => '30111222', 'tipo_documento' => 'DNI',
        ]);
        $venta = Venta::factory()->create(['cliente_id' => $cliente->id, 'tipo_comprobante' => 'B', 'total' => 15000]);
        // Precio neto guardado 6.198,35 por 2 unidades; con IVA la línea da 15.000.
        $venta->items()->create([
            'descripcion' => 'Grifería FV', 'cantidad' => 2, 'precio_unitario' => 6198.35, 'subtotal' => 12396.69, 'subtotal_con_iva' => 15000,
        ]);
        Cobro::factory()->create(['venta_id' => $venta->id, 'monto' => 10000]);
        $venta->comprobanteFiscal()->create(['tipo_comprobante' => 'B', 'numero' => '0009-00000012', 'estado' => 'aprobado']);

        $orden = $this->crearOrden(['venta_id' => $venta->id, 'comprador_nombre' => 'Juan Pérez', 'comprador_apodo' => 'JUANPEREZ',
            'payload' => ['shipping' => ['id' => 4400001]]]);
        $conversacion = $this->postVenta('555000111', $orden->id);

        $r = $this->getJson("/mensajeria/{$conversacion->id}/contexto")->assertOk();

        $r->assertJsonPath('tipo', 'post_venta')
            ->assertJsonPath('sincronizada', true)
            ->assertJsonPath('ordenes.0.comprador', 'Juan Pérez (JUANPEREZ)')
            ->assertJsonPath('ordenes.0.envio_id', 4400001)
            ->assertJsonPath('ordenes.0.venta.id', $venta->id)
            ->assertJsonPath('ordenes.0.venta.url', route('ventas.show', $venta))
            ->assertJsonPath('ordenes.0.venta.cliente.nombre', 'Juan Pérez')
            ->assertJsonPath('ordenes.0.venta.cliente.email', 'juan@example.com')
            ->assertJsonPath('ordenes.0.venta.cliente.documento', 'DNI 30111222')
            ->assertJsonPath('ordenes.0.venta.items.0.descripcion', 'Grifería FV')
            // El unitario que se muestra es el final, y cierra contra el subtotal de al lado.
            ->assertJsonPath('ordenes.0.venta.items.0.precio_unitario', 7500)
            ->assertJsonPath('ordenes.0.venta.items.0.subtotal', 15000)
            ->assertJsonPath('ordenes.0.venta.cobrado', 10000)
            ->assertJsonPath('ordenes.0.venta.saldo', 5000)
            ->assertJsonPath('ordenes.0.venta.estado_cobro', 'Cobro parcial')
            ->assertJsonPath('ordenes.0.venta.comprobante_fiscal.tipo', 'Factura B')
            ->assertJsonPath('ordenes.0.venta.comprobante_fiscal.estado_arca', 'Autorizado');
    }

    public function test_orden_sin_venta_muestra_los_datos_de_la_orden(): void
    {
        $orden = $this->crearOrden(['total' => 2500]);
        MercadoLibreOrdenItem::create([
            'ml_orden_id' => $orden->id, 'ml_item_id' => 'MLA111', 'titulo' => 'Sifón', 'cantidad' => 2,
            'precio_unitario' => 1250, 'total_linea' => 2500,
        ]);
        $conversacion = $this->postVenta();

        $this->getJson("/mensajeria/{$conversacion->id}/contexto")
            ->assertOk()
            ->assertJsonPath('ordenes.0.venta', null)
            ->assertJsonPath('ordenes.0.items.0.descripcion', 'Sifón')
            ->assertJsonPath('ordenes.0.items.0.subtotal', 2500);

        // Al abrir el panel se completa el vínculo que faltaba.
        $this->assertSame($orden->id, $conversacion->fresh()->ml_orden_id);
    }

    public function test_pack_no_sincronizado(): void
    {
        $conversacion = $this->postVenta('999');

        $this->getJson("/mensajeria/{$conversacion->id}/contexto")
            ->assertOk()
            ->assertJson(['sincronizada' => false, 'ordenes' => [], 'pack_id' => '999']);
    }

    public function test_carrito_muestra_todas_las_ordenes_del_pack(): void
    {
        $this->crearOrden(['ml_order_id' => '2000001', 'ml_pack_id' => '3000009']);
        $this->crearOrden(['ml_order_id' => '2000002', 'ml_pack_id' => '3000009']);
        $this->crearOrden(['ml_order_id' => '2000003', 'ml_pack_id' => '3000010']);
        $conversacion = $this->postVenta('3000009');

        $this->getJson("/mensajeria/{$conversacion->id}/contexto")
            ->assertOk()
            ->assertJsonCount(2, 'ordenes');
    }

    public function test_estado_del_envio_y_falla_de_ml(): void
    {
        $this->crearOrden(['ml_order_id' => '2000001', 'ml_pack_id' => '3000009', 'payload' => ['shipping' => ['id' => 111]]]);
        $this->crearOrden(['ml_order_id' => '2000002', 'ml_pack_id' => '3000009', 'payload' => ['shipping' => ['id' => 222]]]);
        $conversacion = $this->postVenta('3000009');

        Http::fake([
            'api.mercadolibre.com/shipments/111' => Http::response([
                'status' => 'shipped', 'substatus' => 'out_for_delivery', 'tracking_number' => 'ABC123', 'logistic_type' => 'xd_drop_off',
            ]),
            'api.mercadolibre.com/shipments/222' => Http::response(['message' => 'error'], 500),
        ]);

        $this->getJson("/mensajeria/{$conversacion->id}/envio")
            ->assertOk()
            ->assertJsonPath('envios.0.estado', 'En camino')
            ->assertJsonPath('envios.0.seguimiento', 'ABC123')
            ->assertJsonPath('envios.0.logistica', 'Colecta')
            ->assertJsonPath('envios.1.error', 'No se pudo consultar el estado del envío en Mercado Libre');
    }

    public function test_pregunta_vinculada_muestra_producto_y_compras_anteriores(): void
    {
        $producto = Producto::factory()->create(['nombre' => 'Vanitory 60', 'codigo' => 'VAN60', 'precio_venta' => 90000]);
        $deposito = Deposito::query()->first() ?? Deposito::create(['nombre' => 'General']);
        Stock::create(['producto_id' => $producto->id, 'deposito_id' => $deposito->id, 'cantidad' => 4]);
        MercadoLibrePublicacionProducto::create([
            'ml_item_id' => 'MLA111', 'producto_id' => $producto->id, 'titulo_ml' => 'Vanitory 60 cm',
            'precio_publicado' => 99000, 'listing_type_id' => 'gold_special', 'logistic_type' => 'fulfillment',
        ]);

        $venta = Venta::factory()->create();
        for ($i = 1; $i <= 12; $i++) {
            $this->crearOrden(['ml_order_id' => (string) (7000 + $i), 'fecha_creada' => now()->subDays($i),
                'venta_id' => $i === 1 ? $venta->id : null]);
        }

        $conversacion = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA111',
            'ml_publicacion_producto_id' => MercadoLibrePublicacionProducto::first()->id, 'estado' => 'pendiente',
        ]);

        $this->getJson("/mensajeria/{$conversacion->id}/contexto")
            ->assertOk()
            ->assertJsonPath('publicacion.url', 'https://articulo.mercadolibre.com.ar/MLA-111')
            ->assertJsonPath('publicacion.precio_publicado', 99000)
            ->assertJsonPath('publicacion.tipo', 'Clásica')
            ->assertJsonPath('publicacion.logistica', 'Full')
            ->assertJsonPath('publicacion.vinculada', true)
            ->assertJsonPath('producto.codigo', 'VAN60')
            ->assertJsonPath('producto.stock_total', 4)
            ->assertJsonCount(10, 'compras_anteriores')
            ->assertJsonPath('compras_anteriores.0.ml_order_id', '7001')
            ->assertJsonPath('compras_anteriores.0.venta_url', route('ventas.show', $venta))
            ->assertJsonPath('compras_anteriores.1.venta_url', null);
    }

    public function test_pregunta_sin_vincular(): void
    {
        $conversacion = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA222', 'estado' => 'pendiente',
        ]);

        $this->getJson("/mensajeria/{$conversacion->id}/contexto")
            ->assertOk()
            ->assertJsonPath('publicacion.vinculada', false)
            ->assertJsonPath('publicacion.url', 'https://articulo.mercadolibre.com.ar/MLA-222')
            ->assertJsonPath('producto', null)
            ->assertJsonCount(0, 'compras_anteriores');
    }
}
