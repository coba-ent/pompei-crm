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
use App\Services\Arca\Excepciones\ArcaNoDisponibleException;
use App\Services\Arca\Excepciones\ArcaRechazoException;
use App\Services\Arca\ResultadoEnvio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Spec 109 — envío masivo a ARCA desde el listado de Ventas.
 *
 * `EnvioArcaVenta` se mockea: no se contacta ARCA ni siquiera en homologación. Lo que se verifica
 * acá es la **orquestación**, que es donde vive el riesgo de esta spec. La emisión en sí ya está
 * cubierta por los tests de spec 034/040.
 */
class EnvioMasivoArcaTest extends TestCase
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

    private function aprobar(Venta $venta): ComprobanteFiscal
    {
        return ComprobanteFiscal::create([
            'comprobantable_type' => Venta::class,
            'comprobantable_id' => $venta->id,
            'punto_venta_id' => PuntoVenta::first()->id,
            'tipo_comprobante' => $venta->tipo_comprobante,
            'numero' => '0001-0000000'.$venta->id,
            'cae' => '7123456789000'.$venta->id,
            'cae_vencimiento' => now()->addDays(10),
            'estado' => 'aprobado',
        ]);
    }

    // ---------------------------------------------------------------- previsualización

    public function test_previsualizar_clasifica_enviables_y_omitidas_con_motivo(): void
    {
        $enviable = $this->crearVenta('B');
        $noFiscal = $this->crearVenta('E');
        $yaFacturada = $this->crearVenta('B');
        $this->aprobar($yaFacturada);

        $response = $this->postJson(route('ventas.arca.masivo.previsualizar'), [
            'ids' => [$enviable->id, $noFiscal->id, $yaFacturada->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('total_seleccionadas', 3)
            ->assertJsonPath('total_enviables', 1)
            ->assertJsonPath('total_omitidas', 2)
            ->assertJsonPath('enviables.0.id', $enviable->id);

        $motivos = collect($response->json('omitidas'))->pluck('motivo', 'id');
        $this->assertStringContainsString('no es fiscal', $motivos[$noFiscal->id]);
        $this->assertStringContainsString('CAE aprobado', $motivos[$yaFacturada->id]);
    }

    /**
     * "Seleccionar las N ventas": el server corre el MISMO pipeline de la DataTable (filtros +
     * buscador global) y devuelve los ids. Si sólo aplicara los filtros del panel, con algo escrito
     * en el buscador se seleccionarían ventas que la tabla no está mostrando.
     */
    public function test_ids_del_filtro_respeta_el_buscador_de_la_tabla(): void
    {
        $a = $this->crearVenta('B');
        $b = $this->crearVenta('B');
        $a->cliente->update(['nombre' => 'Zapata Hnos']);
        $b->cliente->update(['nombre' => 'Otro Cliente']);

        $columnas = [
            ['data' => 'id', 'name' => 'id', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['data' => 'cliente', 'name' => 'cliente.nombre', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
        ];

        $todas = $this->postJson(route('ventas.arca.masivo.ids'), [
            'draw' => 1, 'columns' => $columnas, 'search' => ['value' => '', 'regex' => 'false'],
        ])->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $todas->json('ids'));

        $buscadas = $this->postJson(route('ventas.arca.masivo.ids'), [
            'draw' => 1, 'columns' => $columnas, 'search' => ['value' => 'Zapata', 'regex' => 'false'],
        ])->assertOk();
        $this->assertSame([$a->id], $buscadas->json('ids'));
        $this->assertSame(1, $buscadas->json('total'));
    }

    /** Ampliación 06/12/2026: las importadas de Contagram nunca entran en un envío masivo. */
    public function test_ventas_importadas_de_contagram_se_omiten_con_motivo(): void
    {
        $nueva = $this->crearVenta('B');
        $importada = $this->crearVenta('B');
        $importada->forceFill(['legacy_id' => 99001])->save();
        $sinFiscal = $this->crearVenta('B');
        $sinFiscal->forceFill(['sin_comprobante_fiscal' => true])->save();

        $response = $this->postJson(route('ventas.arca.masivo.previsualizar'), [
            'ids' => [$nueva->id, $importada->id, $sinFiscal->id],
        ])->assertOk()
            ->assertJsonPath('total_enviables', 1)
            ->assertJsonPath('enviables.0.id', $nueva->id);

        $motivos = collect($response->json('omitidas'))->pluck('motivo', 'id');
        $this->assertStringContainsString('importada de Contagram', $motivos[$importada->id]);
        $this->assertStringContainsString('importada de Contagram', $motivos[$sinFiscal->id]);
    }

    /** La reevaluación de la tanda aplica la misma exclusión: no se emite aunque llegue el id. */
    public function test_la_tanda_no_emite_una_venta_importada_aunque_reciba_su_id(): void
    {
        $importada = $this->crearVenta('B');
        $importada->forceFill(['legacy_id' => 99002])->save();

        $this->mock(EnvioArcaVenta::class, function ($mock) {
            $mock->shouldNotReceive('enviar');
        });

        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$importada->id]])
            ->assertOk()
            ->assertJsonPath('resultados.0.estado', 'omitida');
    }

    /**
     * ARCA rechaza (10016) un comprobante con fecha anterior al último autorizado: el lote sale
     * ordenado por fecha de emisión para que el orden de envío no provoque rechazos.
     */
    public function test_las_enviables_salen_ordenadas_por_fecha_de_emision(): void
    {
        $posterior = $this->crearVenta('B');
        $anterior = $this->crearVenta('B');
        $posterior->forceFill(['fecha_emision' => now()->toDateString()])->save();
        $anterior->forceFill(['fecha_emision' => now()->subDays(2)->toDateString()])->save();

        $this->postJson(route('ventas.arca.masivo.previsualizar'), [
            'ids' => [$posterior->id, $anterior->id],
        ])->assertOk()
            ->assertJsonPath('enviables.0.id', $anterior->id)
            ->assertJsonPath('enviables.1.id', $posterior->id)
            ->assertJsonStructure(['enviables' => [['id', 'comprobante', 'tipo', 'fecha', 'cliente', 'total']], 'importe_total']);
    }

    public function test_un_id_que_ya_no_existe_se_informa_como_omitido(): void
    {
        $venta = $this->crearVenta('B');

        $response = $this->postJson(route('ventas.arca.masivo.previsualizar'), [
            'ids' => [$venta->id, 987654],
        ])->assertOk()
            ->assertJsonPath('total_seleccionadas', 2)
            ->assertJsonPath('total_enviables', 1)
            ->assertJsonPath('total_omitidas', 1);

        $this->assertSame('La Venta ya no existe.', $response->json('omitidas.0.motivo'));
    }

    public function test_previsualizar_rechaza_un_lote_mas_grande_que_el_maximo(): void
    {
        $ids = range(1, \App\Http\Requests\Venta\EnvioMasivoArcaRequest::MAXIMO + 1);

        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => $ids])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_previsualizar_devuelve_422_sin_certificado_fiscal(): void
    {
        $venta = $this->crearVenta();
        CertificadoFiscal::query()->update(['activo' => false]);

        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => [$venta->id]])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    /** Que no haya nada enviable NO es un error: el usuario necesita ver los motivos (FR-014). */
    public function test_previsualizar_sin_enviables_devuelve_200_con_los_motivos(): void
    {
        $venta = $this->crearVenta('B');
        $this->aprobar($venta);

        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => [$venta->id]])
            ->assertOk()
            ->assertJsonPath('total_enviables', 0)
            ->assertJsonPath('total_omitidas', 1);
    }

    public function test_previsualizar_sin_seleccion_devuelve_422(): void
    {
        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => []])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------- tanda

    public function test_la_tanda_rechaza_mas_ids_que_el_tamano_permitido(): void
    {
        $ids = [];
        for ($i = 0; $i < 11; $i++) {
            $ids[] = $this->crearVenta('B')->id;
        }

        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => $ids])
            ->assertStatus(422);
    }

    /** FR-021: un rechazo es el desenlace de ESA Venta; el resto del lote sigue. */
    public function test_un_rechazo_no_interrumpe_el_resto_de_la_tanda(): void
    {
        $a = $this->crearVenta('B');
        $b = $this->crearVenta('B');
        $c = $this->crearVenta('B');

        $this->mock(EnvioArcaVenta::class, function ($mock) use ($b) {
            $mock->shouldReceive('enviar')->andReturnUsing(function (Venta $venta) use ($b) {
                if ($venta->id === $b->id) {
                    throw new ArcaRechazoException('DocNro 27501362 no se encuentra registrado en los padrones de AFIP');
                }

                return ResultadoEnvio::aprobado($venta->id, null);
            });
        });

        $response = $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$a->id, $b->id, $c->id]]);

        $response->assertOk()->assertJsonPath('arca_no_disponible', false);
        $estados = collect($response->json('resultados'))->pluck('estado', 'id');
        $this->assertSame('aprobado', $estados[$a->id]);
        $this->assertSame('rechazado', $estados[$b->id]);
        $this->assertSame('aprobado', $estados[$c->id]);
    }

    /** FR-020: el texto de ARCA llega literal, sin reformular ni truncar. */
    public function test_el_mensaje_de_rechazo_se_propaga_textual(): void
    {
        $venta = $this->crearVenta('B');
        $textoDeArca = 'El numero de comprobante 15 no es correlativo al ultimo autorizado 12';

        $this->mock(EnvioArcaVenta::class, function ($mock) use ($textoDeArca) {
            $mock->shouldReceive('enviar')->andThrow(new ArcaRechazoException($textoDeArca));
        });

        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$venta->id]])
            ->assertOk()
            ->assertJsonPath('resultados.0.mensaje', $textoDeArca);
    }

    /** FR-023: ARCA caído corta la tanda; lo ya emitido se conserva y el resto sale no_enviada. */
    public function test_arca_no_disponible_corta_la_tanda_y_conserva_lo_emitido(): void
    {
        $a = $this->crearVenta('B');
        $b = $this->crearVenta('B');
        $c = $this->crearVenta('B');

        $this->mock(EnvioArcaVenta::class, function ($mock) use ($a) {
            $mock->shouldReceive('enviar')->andReturnUsing(function (Venta $venta) use ($a) {
                if ($venta->id === $a->id) {
                    return ResultadoEnvio::aprobado($venta->id, null);
                }

                throw new ArcaNoDisponibleException('ARCA no responde.');
            });
        });

        $response = $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$a->id, $b->id, $c->id]]);

        $response->assertOk()->assertJsonPath('arca_no_disponible', true);
        $estados = collect($response->json('resultados'))->pluck('estado', 'id');
        $this->assertSame('aprobado', $estados[$a->id]);
        $this->assertSame('no_enviada', $estados[$b->id]);
        // La tercera ni se intentó: una vez caído ARCA no se sigue golpeando el servicio.
        $this->assertSame('no_enviada', $estados[$c->id]);
    }

    // ---------------------------------------------------------------- permisos

    public function test_ambos_endpoints_exigen_permiso_de_ventas(): void
    {
        $venta = $this->crearVenta('B');
        auth()->user()->roles()->detach();

        $this->postJson(route('ventas.arca.masivo.previsualizar'), ['ids' => [$venta->id]])
            ->assertForbidden();
        $this->postJson(route('ventas.arca.masivo.tanda'), ['ids' => [$venta->id]])
            ->assertForbidden();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
