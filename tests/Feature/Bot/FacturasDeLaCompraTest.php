<?php

namespace Tests\Feature\Bot;

use App\Models\NotaCreditoDebito;
use App\Models\Venta;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\Bot\ResultadoFacturas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Spec 127 (T007): qué factura se le puede mandar a un comprador, y cuándo ninguna. */
class FacturasDeLaCompraTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function para(): ResultadoFacturas
    {
        return app(FacturasDeLaCompra::class)->para($this->conversacion->fresh());
    }

    public function test_sin_venta_sin_factura_rechazada_y_aprobada(): void
    {
        $this->prepararBot();
        $this->mensaje('me pasás la factura?');
        $this->assertSame('sin_venta', $this->para()->motivo);

        $venta = $this->facturar(estado: 'rechazado');
        $this->assertSame('sin_factura', $this->para()->motivo);

        $buena = $this->comprobante($venta);
        $this->assertSame([$buena->id], $this->para()->ids());
    }

    public function test_varias_ventas_todas_o_ninguna(): void
    {
        $this->prepararBot([['self_service', 'shipped'], ['self_service', 'shipped']]);
        $this->facturar(0);
        $this->assertSame('falta_una', $this->para()->motivo); // la otra orden todavía sin venta

        $this->facturar(1, estado: 'rechazado');
        $this->assertSame('falta_una', $this->para()->motivo);

        $this->comprobante(Venta::latest('id')->first());
        $this->assertCount(2, $this->para()->facturas);
    }

    public function test_con_nota_de_credito_no(): void
    {
        $this->prepararBot();
        $venta = $this->facturar();
        NotaCreditoDebito::factory()->create(['venta_id' => $venta->id, 'tipo' => 'debito']);
        $this->assertTrue($this->para()->ok());

        NotaCreditoDebito::factory()->create(['venta_id' => $venta->id, 'tipo' => 'credito']);
        $this->assertSame('nota_credito', $this->para()->motivo);
    }

    public static function letras(): array
    {
        return [
            ['me pasas la factura?', []], ['necesito la factura a nombre de mi esposa', []], ['mandame la factura a mi mail', []],
            ['me mandan la factura a la dirección?', []], ['factura a este correo', []], ['la factura a un mail', []],
            ['necesito factura A', ['A']], ['Factura A a nombre de Pérez SA', ['A']], ['FACTURA "A"', ['A']], ['factura tipo a por favor', ['A']],
            ['quiero factura de tipo B', ['B']], ['me hacés fact. c', ['C']], ['factura A con mi cuit', ['A']],
            ['me llegó factura B y necesito la A', ['A', 'B']], ['hay stock en color a elección?', []],
        ];
    }

    #[DataProvider('letras')]
    public function test_letra_que_nombra_el_comprador(string $texto, array $letras): void
    {
        $this->assertSame($letras, FacturasDeLaCompra::letras($texto));
    }

    public function test_la_letra_tiene_que_ser_la_pedida_y_vale_lo_ultimo(): void
    {
        $this->prepararBot();
        $this->facturar(letra: 'B');
        $this->mensaje('necesito factura A', fecha: '2026-12-15 14:00');
        $this->assertSame(['otra_letra', 'La venta tiene factura B y el comprador pide A.'], [$this->para()->motivo, $this->para()->texto]);

        $this->mensaje('perdón, factura B está bien', fecha: '2026-12-15 14:10');
        $this->assertTrue($this->para()->ok());
    }

    public static function documentos(): array
    {
        return [
            'mismo CUIT' => ['20123456786', 'mi cuit es 20-12345678-6', null],
            'otro CUIT' => ['30712345671', 'mi cuit es 20-12345678-6', 'otro_cuit'],
            'el CUIT contiene el DNI facturado' => ['12345678', 'cuit 20123456786', null],
            'cliente sin documento' => [null, 'cuit 20123456786', 'otro_cuit'],
            'un número que no es CUIT' => ['30712345671', 'orden 20123456780', null],
        ];
    }

    #[DataProvider('documentos')]
    public function test_documento(?string $facturado, string $texto, ?string $motivo): void
    {
        $this->prepararBot();
        $this->facturar(cuit: $facturado);
        $this->mensaje('necesito la factura, '.$texto);

        $this->assertSame($motivo, $this->para()->motivo);
    }

    public function test_si_dice_que_esta_mal_no_se_manda_hasta_que_haya_una_nueva(): void
    {
        $this->prepararBot();
        $venta = $this->facturar();
        $this->mensaje('la factura está mal, es otro nombre', fecha: '2026-12-15 16:00');
        $this->mensaje('me la pasás?', fecha: '2026-12-15 16:05');
        $this->assertSame('esta_mal', $this->para()->motivo);

        Carbon::setTestNow('2026-12-15 18:00:00');
        $venta->comprobanteFiscal->delete();
        $this->comprobante($venta);
        $this->assertTrue($this->para()->ok());
    }

    public function test_un_reclamo_del_producto_no_es_de_la_factura(): void
    {
        $this->prepararBot();
        $this->facturar();
        $this->mensaje('El botiquín llegó mal. Necesito la factura para reclamar al correo');

        $this->assertTrue($this->para()->ok());
    }
}
