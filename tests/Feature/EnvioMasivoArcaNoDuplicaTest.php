<?php

namespace Tests\Feature;

use App\Models\CertificadoFiscal;
use App\Models\Cliente;
use App\Models\ComprobanteFiscal;
use App\Models\CondicionIva;
use App\Models\Deposito;
use App\Models\FuncionAvanzada;
use App\Models\PuntoVenta;
use App\Models\Rol;
use App\Models\Venta;
use App\Services\Arca\EnvioArcaVenta;
use App\Services\Arca\ResultadoEnvio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Spec 109 — **la barrera contra la doble emisión ante el fisco** (FR-027).
 *
 * Este es el test más importante de la feature. Emitir dos veces la misma factura ante ARCA no es un
 * bug de UI: es un problema legal e impositivo que sólo se corrige con una Nota de Crédito.
 *
 * El riesgo concreto que cubre: en un lote largo pasan minutos entre que se arma la selección y que
 * le toca el turno a la Venta N. Si la elegibilidad se decidiera con los datos leídos al principio,
 * una Venta facturada en el medio (desde otra pantalla, otra pestaña u otro usuario) se emitiría de
 * nuevo. Por eso `procesarTanda()` recarga cada Venta y reconsulta `puedeEnviarseAArca()` justo
 * antes de emitir.
 *
 * Si alguna vez alguien "optimiza" ese recargado, estos tests tienen que ponerse en rojo.
 */
class EnvioMasivoArcaNoDuplicaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
        auth()->user()->roles()->attach($admin->id);

        FuncionAvanzada::create(['clave' => 'facturacion_electronica', 'nombre' => 'Facturacion electronica', 'descripcion' => 'Emitir CAE.', 'orden' => 1, 'disponible' => true, 'activa' => true]);
        PuntoVenta::create(['numero' => 1, 'descripcion' => 'Casa Central', 'por_defecto' => true, 'activo' => true]);
        CertificadoFiscal::create([
            'cuit' => '20111111112',
            'ambiente' => 'homologacion',
            'ruta_certificado' => 'arca/test.crt',
            'ruta_clave_privada' => 'arca/test.key',
            'activo' => true,
        ]);
    }

    private function crearVenta(string $tipoComprobante = 'B'): Venta
    {
        $condicionIva = CondicionIva::firstOrCreate(['nombre' => 'Consumidor Final'], ['codigo_afip' => '5', 'requiere_cuit' => false]);
        $cliente = Cliente::factory()->create(['condicion_iva_id' => $condicionIva->id]);
        $deposito = Deposito::first() ?? Deposito::create(['nombre' => 'Principal', 'activo' => true]);

        $this->postJson(route('ventas.store'), [
            'submit_token' => (string) \Illuminate\Support\Str::uuid(),
            'cliente_id' => $cliente->id,
            'deposito_id' => $deposito->id,
            'fecha_emision' => now()->toDateString(),
            'tipo_comprobante' => $tipoComprobante,
            'items' => [
                ['descripcion' => 'Producto', 'cantidad' => 1, 'precio_unitario' => 1000, 'iva_pct' => '21'],
            ],
        ])->assertCreated();

        return Venta::latest('id')->firstOrFail();
    }

    private function comprobante(Venta $venta, string $estado, int $sufijo = 1): ComprobanteFiscal
    {
        return ComprobanteFiscal::create([
            'comprobantable_type' => Venta::class,
            'comprobantable_id' => $venta->id,
            'punto_venta_id' => PuntoVenta::first()->id,
            'tipo_comprobante' => $venta->tipo_comprobante,
            'numero' => $estado === 'aprobado' ? '0001-0000000'.$sufijo : null,
            'cae' => $estado === 'aprobado' ? '7123456789000'.$sufijo : null,
            'cae_vencimiento' => $estado === 'aprobado' ? now()->addDays(10) : null,
            'estado' => $estado,
            'motivo_rechazo' => $estado === 'rechazado' ? 'Rechazo de prueba' : null,
        ]);
    }

    /**
     * EL CASO CENTRAL: la Venta obtiene CAE entre la previsualización y su turno en la tanda.
     * Tiene que salir `omitida` y `EnvioArcaVenta` NO debe invocarse para ella.
     */
    public function test_una_venta_facturada_despues_de_la_previsualizacion_no_se_emite(): void
    {
        $a = $this->crearVenta('B');
        $seFacturaEnElMedio = $this->crearVenta('B');

        // La previsualización la ve enviable...
        $this->postJson(route('ventas.arca.masivo.previsualizar'), [
            'ids' => [$a->id, $seFacturaEnElMedio->id],
        ])->assertOk()->assertJsonPath('total_enviables', 2);

        // ...pero antes de la tanda alguien la factura desde otra pantalla.
        $this->comprobante($seFacturaEnElMedio, 'aprobado');

        $this->mock(EnvioArcaVenta::class, function ($mock) use ($a, $seFacturaEnElMedio) {
            // Se permite exactamente una invocación, y sólo para la Venta que sigue siendo elegible.
            $mock->shouldReceive('enviar')->once()
                ->with(Mockery::on(fn (Venta $v) => $v->id === $a->id))
                ->andReturn(ResultadoEnvio::aprobado($a->id, null));
            // Para la ya facturada NO debe llamarse nunca: sería la segunda factura ante el fisco.
            $mock->shouldNotReceive('enviar')
                ->with(Mockery::on(fn (Venta $v) => $v->id === $seFacturaEnElMedio->id));
        });

        $response = $this->postJson(route('ventas.arca.masivo.tanda'), [
            'ids' => [$a->id, $seFacturaEnElMedio->id],
        ]);

        $estados = collect($response->json('resultados'))->pluck('estado', 'id');
        $this->assertSame('aprobado', $estados[$a->id]);
        $this->assertSame('omitida', $estados[$seFacturaEnElMedio->id]);

        // Y sobre todo: sigue teniendo UN solo comprobante aprobado.
        $this->assertSame(1, ComprobanteFiscal::where('comprobantable_id', $seFacturaEnElMedio->id)
            ->where('estado', 'aprobado')->count());
    }

    /**
     * El caso de la Venta 24447 (incidente 14/08/2026): rechazo + aprobación conviviendo.
     * `comprobanteFiscal()` tiene que devolver el APROBADO, no el rechazo más viejo. Si alguien
     * redeclara la relación sin el orden explícito, esta Venta volvería a considerarse enviable y
     * se emitiría por segunda vez.
     */
    public function test_venta_con_rechazo_previo_y_aprobacion_se_considera_facturada(): void
    {
        $venta = $this->crearVenta('B');
        $this->comprobante($venta, 'rechazado');       // intento viejo, id menor
        $this->comprobante($venta, 'aprobado', 2);     // reintento exitoso, id mayor

        $this->assertFalse($venta->fresh()->puedeEnviarseAArca());

        $this->mock(EnvioArcaVenta::class, function ($mock) {
            $mock->shouldNotReceive('enviar');
        });

        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$venta->id]])
            ->assertOk()
            ->assertJsonPath('resultados.0.estado', 'omitida');
    }

    /** Un rechazo previo NO bloquea el reintento: la Venta sigue siendo enviable. */
    public function test_venta_con_solo_rechazo_previo_sigue_siendo_enviable(): void
    {
        $venta = $this->crearVenta('B');
        $this->comprobante($venta, 'rechazado');

        $this->assertTrue($venta->fresh()->puedeEnviarseAArca());

        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => [$venta->id]])
            ->assertOk()
            ->assertJsonPath('total_enviables', 1);
    }

    /** FR-023b: el reintento excluye las que ya obtuvieron CAE en el intento anterior. */
    public function test_el_reintento_no_reenvia_las_ya_aprobadas(): void
    {
        $yaEmitida = $this->crearVenta('B');
        $pendiente = $this->crearVenta('B');
        $this->comprobante($yaEmitida, 'aprobado');

        $this->mock(EnvioArcaVenta::class, function ($mock) use ($pendiente) {
            $mock->shouldReceive('enviar')->once()
                ->with(Mockery::on(fn (Venta $v) => $v->id === $pendiente->id))
                ->andReturn(ResultadoEnvio::aprobado($pendiente->id, null));
        });

        $response = $this->postJson(route('ventas.arca.masivo.tanda'), [
            'ids' => [$yaEmitida->id, $pendiente->id],
        ]);

        $estados = collect($response->json('resultados'))->pluck('estado', 'id');
        $this->assertSame('omitida', $estados[$yaEmitida->id]);
        $this->assertSame('aprobado', $estados[$pendiente->id]);
    }

    /** FR-024a: las Ventas se envían de a una y en orden, nunca concurrentemente. */
    public function test_el_envio_es_secuencial_y_en_orden(): void
    {
        $a = $this->crearVenta('B');
        $b = $this->crearVenta('B');
        $c = $this->crearVenta('B');

        $orden = [];
        $this->mock(EnvioArcaVenta::class, function ($mock) use (&$orden) {
            $mock->shouldReceive('enviar')->times(3)->andReturnUsing(function (Venta $venta) use (&$orden) {
                $orden[] = $venta->id;

                return ResultadoEnvio::aprobado($venta->id, null);
            });
        });

        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$a->id, $b->id, $c->id]])
            ->assertOk();

        $this->assertSame([$a->id, $b->id, $c->id], $orden);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
