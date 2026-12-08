<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Seguimientos\ProductoRecambio;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Venta;
use App\Models\VentaItem;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 — US3: recordatorio de recambio por compra y lista manual. */
class RecambioTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    private Producto $cartucho;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
        $this->cartucho = Producto::factory()->create(['nombre' => 'Cartucho carbon activado CAG-10 H2O Natura DERVICH 29333']);
    }

    private function marcar(int $meses = 12, bool $anteriores = false): ProductoRecambio
    {
        $this->postJson(route('seguimientos.recambio.productos.guardar'), [
            'producto_id' => $this->cartucho->id, 'intervalo_meses' => $meses, 'nombre_mensaje' => 'el cartucho del purificador', 'incluir_anteriores' => $anteriores ? 1 : 0,
        ])->assertOk();

        return ProductoRecambio::sole();
    }

    private function venta(Cliente $cliente, string $fecha, ?Producto $producto = null): Venta
    {
        $venta = Venta::factory()->create(['cliente_id' => $cliente->id, 'fecha_emision' => $fecha]);
        VentaItem::create(['venta_id' => $venta->id, 'producto_id' => ($producto ?? $this->cartucho)->id, 'descripcion' => 'x', 'cantidad' => 1, 'precio_unitario' => 100, 'iva_pct' => '21', 'subtotal' => 100, 'subtotal_con_iva' => 121]);

        return $venta;
    }

    private function procesar(): void
    {
        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true])->assertSuccessful();
    }

    private function programado(int $clienteId): ?Seguimiento
    {
        return Seguimiento::where('cliente_id', $clienteId)->where('estado', EstadoSeguimiento::Programado->value)->first();
    }

    public function test_venta_nueva_programa_a_un_intervalo_a_las_diez(): void
    {
        $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $c = $this->cliente();
        $v = $this->venta($c, '2026-12-09');

        $this->procesar();

        $s = $this->programado($c->id);
        $this->assertSame(TipoSeguimiento::Recambio, $s->tipo);
        $this->assertSame(OrigenSeguimiento::Compra, $s->origen);
        $this->assertSame($v->id, $s->venta_id);
        $this->assertSame('2027-12-09 13:00:00', $s->programado_para->format('Y-m-d H:i:s'));
        $this->assertSame(RecambioCliente::ORIGEN_COMPRA, RecambioCliente::sole()->origen);
    }

    public function test_venta_anterior_a_marcar_no_entra_sin_incluir_anteriores(): void
    {
        $c = $this->cliente();
        $this->venta($c, '2026-06-01');
        Carbon::setTestNow(now()->addMinute());
        $this->marcar(12);

        $this->procesar();

        $this->assertNull($this->programado($c->id));
        $this->assertSame(0, RecambioCliente::count());
    }

    public function test_segunda_compra_reprograma_sin_duplicar(): void
    {
        $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $c = $this->cliente();
        $this->venta($c, '2026-12-09');
        $this->procesar();
        Carbon::setTestNow(now()->addMinute());
        $this->venta($c, '2027-01-15');
        $this->procesar();

        $this->assertSame(1, Seguimiento::where('cliente_id', $c->id)->count());
        $this->assertSame('2028-01-15', $this->programado($c->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));
    }

    public function test_venta_eliminada_recalcula_desde_la_anterior_o_cancela(): void
    {
        $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $c = $this->cliente();
        $primera = $this->venta($c, '2026-12-09');
        $segunda = $this->venta($c, '2026-12-10');
        $this->procesar();
        $this->assertSame($segunda->id, $this->programado($c->id)->venta_id);

        // Borrado lógico directo: el observer de stock de Venta pide un depósito que este test no arma.
        Venta::whereKey($segunda->id)->update(['deleted_at' => now()]);
        $this->procesar();
        $this->assertSame($primera->id, $this->programado($c->id)->venta_id);
        $this->assertSame('2027-12-09', $this->programado($c->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));

        Venta::whereKey($primera->id)->update(['deleted_at' => now()]);
        $this->procesar();
        $this->assertNull($this->programado($c->id));
        $this->assertSame(MotivoSeguimiento::VentaEliminada, Seguimiento::where('cliente_id', $c->id)->latest('id')->first()->motivo);
    }

    public function test_cliente_comodin_no_genera(): void
    {
        $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $cf = $this->cliente(['nombre' => 'CONSUMIDOR FINAL', 'nombre_pila' => null]);
        $this->venta($cf, '2026-12-09');

        $this->procesar();

        $this->assertSame(0, Seguimiento::count());
    }

    public function test_quitar_excluye_aunque_vuelva_a_comprar_y_restaurar(): void
    {
        $p = $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $c = $this->cliente();
        $this->venta($c, '2026-12-09');
        $this->procesar();
        $integrante = RecambioCliente::sole();

        $this->deleteJson(route('seguimientos.recambio.clientes.quitar', [$p, $integrante]))->assertOk();
        $this->assertNull($this->programado($c->id));
        Carbon::setTestNow(now()->addMinute());
        $this->venta($c, '2026-12-20');
        $this->procesar();
        $this->assertNull($this->programado($c->id));

        $this->postJson(route('seguimientos.recambio.clientes.restaurar', [$p, $integrante]))->assertOk();
        $this->procesar();
        $this->assertSame('2027-12-20', $this->programado($c->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));
    }

    public function test_agregar_a_mano_con_fecha_y_telefono(): void
    {
        $p = $this->marcar(12);
        $c = $this->cliente(['telefono_celular' => null]);

        $this->postJson(route('seguimientos.recambio.clientes.agregar', $p), ['cliente_id' => $c->id, 'proxima_fecha' => '2027-02-01', 'telefono' => '249 401-5745'])->assertOk();

        $s = $this->programado($c->id);
        $this->assertSame(OrigenSeguimiento::Manual, $s->origen);
        $this->assertSame('+5492494015745', $s->telefono);
        $this->assertSame('2027-02-01 13:00:00', $s->programado_para->format('Y-m-d H:i:s'));
    }

    public function test_incluir_anteriores_programa_futuros_y_deja_vencidos_para_decidir(): void
    {
        $futuro = $this->cliente();
        $vencido = $this->cliente(['nombre' => 'Otro']);
        $this->venta($futuro, '2026-06-01');
        $this->venta($vencido, '2025-06-01');
        Carbon::setTestNow(now()->addMinute());

        $p = $this->marcar(12, true);

        $this->assertSame('2027-06-01', $this->programado($futuro->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));
        $this->assertNull($this->programado($vencido->id));
        $this->assertTrue(RecambioCliente::where('cliente_id', $vencido->id)->sole()->vencido_pendiente);

        $this->postJson(route('seguimientos.recambio.vencidos.aceptar', $p), ['todos' => 1, 'proxima_fecha' => '2026-12-15'])->assertOk();
        $this->assertSame('2026-12-15', $this->programado($vencido->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));
        $this->assertFalse(RecambioCliente::where('cliente_id', $vencido->id)->sole()->vencido_pendiente);

        // Reconciliar después no lo vuelve a marcar vencido ni lo cancela.
        $this->procesar();
        $this->assertNotNull($this->programado($vencido->id));
    }

    public function test_cambiar_intervalo_recalcula_solo_los_de_compra_y_desmarcar_cancela(): void
    {
        $p = $this->marcar(12);
        Carbon::setTestNow(now()->addMinute());
        $porCompra = $this->cliente();
        $this->venta($porCompra, '2026-12-09');
        $this->procesar();
        $manual = $this->cliente(['nombre' => 'Manual']);
        $this->postJson(route('seguimientos.recambio.clientes.agregar', $p), ['cliente_id' => $manual->id, 'proxima_fecha' => '2027-02-01'])->assertOk();

        $this->putJson(route('seguimientos.recambio.productos.actualizar', $p), ['intervalo_meses' => 6, 'activo' => 1])->assertOk();
        $this->assertSame('2027-06-09', $this->programado($porCompra->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));
        $this->assertSame('2027-02-01', $this->programado($manual->id)->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));

        $this->putJson(route('seguimientos.recambio.productos.actualizar', $p), ['intervalo_meses' => 6, 'activo' => 0])->assertOk();
        $this->assertSame(0, Seguimiento::where('estado', 'programado')->count());
        $this->assertSame(MotivoSeguimiento::ProductoSinRecambio, Seguimiento::first()->motivo);
    }

    public function test_envio_sin_pdf_y_programa_el_siguiente(): void
    {
        $this->fakeMeta();
        $p = $this->marcar(12);
        $c = $this->cliente();
        $this->postJson(route('seguimientos.recambio.clientes.agregar', $p), ['cliente_id' => $c->id, 'proxima_fecha' => '2026-12-09'])->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-09 16:00:00', 'UTC'));

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        Http::assertNotSent(fn (PeticionHttp $r) => str_ends_with($r->url(), '/media'));
        Http::assertSent(function (PeticionHttp $r) {
            if (! str_ends_with($r->url(), '/messages')) {
                return false;
            }
            $t = $r->data()['template'];
            $this->assertSame('crm_recordatorio_recambio', $t['name']);
            $this->assertCount(1, $t['components']);
            $this->assertSame('el cartucho del purificador', $t['components'][0]['parameters'][1]['text']);

            return true;
        });

        $enviado = Seguimiento::where('estado', 'enviado')->sole();
        $this->assertSame('recambio', $enviado->mensaje->origen_tipo);
        $siguiente = $this->programado($c->id);
        $this->assertSame('2027-12-09', $siguiente->programado_para->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d'));

        // La reconciliación no lo vuelve a generar ni lo pisa.
        $this->procesar();
        $this->assertSame(2, Seguimiento::where('cliente_id', $c->id)->count());
    }

    public function test_recambio_solo_admin(): void
    {
        $this->actingAs($this->usuarioCon(['seguimientos.ver', 'seguimientos.gestionar']));
        $this->getJson(route('seguimientos.recambio.productos'))->assertForbidden();
    }
}
