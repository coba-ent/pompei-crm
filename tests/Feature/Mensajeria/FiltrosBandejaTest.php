<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 129: filtros, búsqueda y orden de la bandeja. */
class FiltrosBandejaTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    /** @param array<int, array{0: string, 1: int, 2?: string}> $mensajes origen, hace cuántos minutos y texto */
    private function conversacion(string $apodo, array $mensajes, array $datos = []): MercadoLibreConversacion
    {
        $c = MercadoLibreConversacion::create($datos + [
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'comprador_nickname' => $apodo, 'estado' => 'pendiente',
        ]);
        foreach ($mensajes as $i => $m) {
            $c->mensajes()->create(['ml_id' => "$apodo-$i", 'origen' => $m[0], 'texto' => $m[2] ?? 'hola', 'enviado_en' => now()->subMinutes($m[1])]);
        }
        $c->recalcularEstado();
        $c->save();

        return $c;
    }

    private function pedir(array $filtros = [], string $buscar = ''): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/mensajeria/datatable?'.http_build_query($filtros + [
            'draw' => 1, 'start' => 0, 'length' => 50, 'search' => ['value' => $buscar, 'regex' => 'false'],
            'order' => [['column' => 2, 'dir' => 'desc']],
            'columns' => [
                ['data' => '', 'name' => 'comprador', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'estado', 'name' => 'estado', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'ultimo_mensaje_en', 'name' => 'ultimo_mensaje_en', 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
        ]))->assertOk();
    }

    /** @return list<string> */
    private function apodos(array $filtros = [], string $buscar = ''): array
    {
        return array_column($this->pedir($filtros, $buscar)->json('data'), 'comprador_nickname');
    }

    public function test_estado_y_la_mas_reciente_primero(): void
    {
        // Manda el último mensaje, no desde cuándo espera (pedido de Tania, 16/12/2026).
        $this->conversacion('INSISTE', [['negocio', 900], ['comprador', 600], ['comprador', 1]]);
        $this->conversacion('NUEVA', [['comprador', 30]]);
        $this->conversacion('MEDIA', [['comprador', 5000], ['negocio', 4000], ['comprador', 300]]);
        $this->conversacion('LISTA', [['comprador', 20], ['negocio', 10]]);

        $this->assertSame(['INSISTE', 'NUEVA', 'MEDIA'], $this->apodos(['estado' => 'pendiente']));
        $this->assertSame(['LISTA'], $this->apodos(['estado' => 'respondida']));
        $this->assertSame(['INSISTE', 'LISTA', 'NUEVA', 'MEDIA'], $this->apodos());
    }

    public function test_tipo_gestion_y_cantidades_se_combinan(): void
    {
        $this->conversacion('PREGUNTA', [['comprador', 5]], ['tipo' => 'pregunta']);
        $factura = $this->conversacion('FACTURA', [['comprador', 9], ['negocio', 8]]);
        $factura->gestiones()->create(['tipo' => 'factura', 'detalle' => 'x', 'estado' => 'abierta']);
        $cambio = $this->conversacion('CAMBIO', [['comprador', 7]]);
        $cambio->gestiones()->create(['tipo' => 'cambio', 'detalle' => 'x', 'estado' => 'abierta']);
        $cambio->gestiones()->create(['tipo' => 'factura', 'detalle' => 'x', 'estado' => 'resuelta']);

        $this->assertSame(['PREGUNTA'], $this->apodos(['tipo' => 'pregunta']));
        $this->assertSame(['CAMBIO', 'FACTURA'], $this->apodos(['gestion' => '1']));
        $this->assertSame(['FACTURA'], $this->apodos(['gestion' => 'factura']));
        $this->assertSame([], $this->apodos(['gestion' => 'factura', 'estado' => 'pendiente']));
        $this->assertCount(3, $this->apodos(['estado' => 'otro', 'tipo' => 'x', 'gestion' => 'y']));
        $this->getJson('/mensajeria/datatable?draw=1&start=0&length=10&tipo[]=pregunta')->assertOk()->assertJsonPath('recordsTotal', 3);

        $this->pedir(['tipo' => 'post_venta', 'estado' => 'respondida'])
            ->assertJsonPath('pendientes', 1)->assertJsonPath('recordsFiltered', 1)->assertJsonPath('recordsTotal', 3);
        $this->pedir([], 'PREGUNTA')->assertJsonPath('pendientes', 2)->assertJsonPath('recordsFiltered', 1);
    }

    public function test_busca_por_orden_carrito_producto_y_texto(): void
    {
        $orden = $this->crearOrden(['ml_order_id' => '2000011111111', 'comprador_nombre' => 'Laura Gómez']);
        $orden->items()->create(['ml_item_id' => 'MLA1', 'titulo' => 'Vanitory 60 blanco', 'cantidad' => 1, 'precio_unitario' => 1, 'total_linea' => 1]);
        $this->conversacion('SIMPLE', [['comprador', 5, 'llega el martes?']], ['ml_orden_id' => $orden->id, 'pack_id_ml' => '2000011111111']);
        $this->crearOrden(['ml_order_id' => '2000022222222', 'ml_pack_id' => '2000099999999']);
        $this->conversacion('CARRITO', [['comprador', 9, 'quiero un cambio'], ['comprador', 4, 'gracias']], ['pack_id_ml' => '2000099999999']);
        $producto = Producto::factory()->create(['nombre' => 'Botiquin triptico 60']);
        $vinculo = MercadoLibrePublicacionProducto::create(['ml_item_id' => 'MLA1353195019', 'producto_id' => $producto->id, 'titulo_ml' => 'Espejo con luz']);
        $this->conversacion('DUDA', [['comprador', 3, 'que medidas tiene?']], ['tipo' => 'pregunta', 'publicacion_id_ml' => 'MLA1353195019', 'ml_publicacion_producto_id' => $vinculo->id]);

        foreach ([
            '2000011111111' => ['SIMPLE'], '#2000011111111' => ['SIMPLE'], 'laura' => ['SIMPLE'], 'vanitory blanco' => ['SIMPLE'],
            '2000022222222' => ['CARRITO'], '2000099999999' => ['CARRITO'], 'cambio' => ['CARRITO'],
            'botiquin' => ['DUDA'], 'luz medidas' => ['DUDA'], 'MLA1353195019' => ['DUDA'], 'duda' => ['DUDA'],
            '60' => ['DUDA', 'SIMPLE'], '2222' => [], 'vanitory luz' => [],
        ] as $texto => $esperado) {
            $this->assertSame($esperado, $this->apodos([], (string) $texto), "Buscando: $texto");
        }
        $this->assertSame([], $this->apodos(['tipo' => 'post_venta'], 'botiquin'));
    }

    public function test_la_pantalla_ofrece_los_filtros(): void
    {
        $this->get('/mensajeria')->assertOk()->assertSee('Pendientes')->assertSee('Respondidas')
            ->assertSee('Factura pedida')->assertSee('Mensajes post-venta');
    }
}
