<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CuentaTesoreria;
use App\Models\Deposito;
use App\Models\MovimientoTesoreria;
use App\Models\Rol;
use App\Models\Venta;
use App\Services\Ingresos\Cobranzas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 14/12/2026 — pasar una venta de A a B devolvía 500: conservaba el número y ya había una B con ese
 * mismo número (la serie interna es correlativa por letra y (tipo, número) es único).
 */
class VentaCambioDeLetraTest extends TestCase
{
    use RefreshDatabase;

    private Cliente $cliente;

    private Deposito $deposito;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->attach(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        $this->cliente = Cliente::factory()->create();
        $this->deposito = Deposito::create(['nombre' => 'Principal', 'activo' => true]);
    }

    private function datos(string $letra): array
    {
        return [
            'cliente_id' => $this->cliente->id,
            'deposito_id' => $this->deposito->id,
            'fecha_emision' => '2026-12-14',
            'tipo_comprobante' => $letra,
            'items' => [['descripcion' => 'Flete', 'cantidad' => 1, 'precio_unitario' => 100, 'iva_pct' => '21']],
        ];
    }

    private function crear(string $letra): Venta
    {
        $this->postJson(route('ventas.store'), $this->datos($letra) + ['submit_token' => (string) Str::uuid()])->assertCreated();

        return Venta::latest('id')->firstOrFail();
    }

    public function test_cambiar_la_letra_toma_el_siguiente_numero_de_la_serie_nueva(): void
    {
        $this->crear('B');
        $this->crear('B');
        $a = $this->crear('A');
        $this->assertSame('0001-00000001', $a->nro_comprobante); // mismo número que la primera B

        $this->putJson(route('ventas.update', $a), $this->datos('B'))->assertOk();

        $this->assertSame(['B', '0001-00000003'], [$a->fresh()->tipo_comprobante, $a->fresh()->nro_comprobante]);
    }

    public function test_sin_cambiar_la_letra_conserva_el_numero(): void
    {
        $a = $this->crear('A');
        $this->crear('A');

        $this->putJson(route('ventas.update', $a), $this->datos('A'))->assertOk();

        $this->assertSame('0001-00000001', $a->fresh()->nro_comprobante);
    }

    public function test_el_movimiento_de_tesoreria_del_cobro_sigue_al_numero_nuevo(): void
    {
        $this->crear('B');
        $a = $this->crear('A');
        $ajena = $this->crear('A');
        $cuenta = CuentaTesoreria::factory()->create(['saldo_inicial' => 0]);
        $args = fn (Venta $v) => [$v, 121.0, $cuenta, now()];
        $cobro = app(Cobranzas::class)->registrarCobro(...$args($a));
        $cobroAjeno = app(Cobranzas::class)->registrarCobro(...$args($ajena));

        $this->putJson(route('ventas.update', $a), $this->datos('B'))->assertOk();

        $this->assertSame('0001-00000002', MovimientoTesoreria::where('origen_id', $cobro->id)->value('nro_comprobante'));
        $this->assertSame($ajena->nro_comprobante, MovimientoTesoreria::where('origen_id', $cobroAjeno->id)->value('nro_comprobante'));
    }
}
