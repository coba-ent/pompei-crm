<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Models\NotaCreditoDebito;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use App\Services\MercadoLibre\Bot\SaludoInicial;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** Spec 127 (T018): la factura que se aprueba después aparece sola para enviar. */
class SugerenciasDeFacturaTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    private MercadoLibreSugerencia $primera;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->prepararBot();
        $this->mensaje('me pasás la factura?', fecha: '2026-12-15 14:50');
        $this->primera = $this->evaluar();
        $this->assertSame(config('bot_mensajeria.casos.factura.textos.default'), $this->primera->texto_sugerido);
        $this->assertNull($this->primera->adjuntos);
    }

    private function contestada(): void
    {
        $this->contestarCon($this->primera);
        $this->conversacion->update(['estado' => 'respondida']);
    }

    private function revisar(): int
    {
        return app(SugerenciasDeFactura::class)->revisar()['creadas'];
    }

    private function motivo(): ?string
    {
        return app(SugerenciasDeFactura::class)->motivo($this->gestionFactura());
    }

    /** @return Collection<int, MercadoLibreSugerencia> */
    private function vigentes(): Collection
    {
        return $this->conversacion->sugerencias()->vigentes()->orderBy('id')->get();
    }

    public function test_aparece_una_sola_vez_sin_consultar_a_nadie_y_vive_hasta_cerrar_la_gestion(): void
    {
        $this->contestada();
        $this->assertSame(0, $this->revisar());

        $venta = $this->facturar();
        $pedidos = count(Http::recorded());
        $this->assertSame(1, $this->revisar());
        $this->assertSame(0, $this->revisar());

        $s = $this->vigentes()->sole();
        $this->assertSame(['factura_posterior', 'lista', [$venta->comprobanteFiscal->id], 0.0],
            [$s->origen, $s->estado, $s->idsAdjuntos(), (float) $s->costo_usd]);
        // Ya se le había contestado: el saludo va sólo en el primer mensaje (28/12/2026).
        $this->assertSame(SaludoInicial::sinSaludo(config('bot_mensajeria.casos.factura.textos.con_factura')), $s->texto_sugerido);
        $this->assertCount($pedidos, Http::recorded());

        $this->gestionFactura()->update(['estado' => 'resuelta']);
        $this->assertCount(0, $this->vigentes());
    }

    public function test_sin_contestar_reemplaza_la_de_48_horas_y_es_la_primera_respuesta(): void
    {
        $this->facturar();
        $this->assertSame(1, $this->revisar());

        $s = $this->vigentes()->sole();
        $this->assertSame('mensaje', $s->origen);
        $this->assertNotNull($this->primera->fresh()->reemplazada_en);
        $this->assertSame($s->id, $this->gestionFactura()->ml_sugerencia_id);
    }

    public function test_no_aparece_con_la_gestion_cerrada_ni_con_el_bot_apagado(): void
    {
        $this->contestada();
        $this->facturar();

        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->assertSame(0, $this->revisar());
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);

        $this->gestionFactura()->update(['estado' => 'resuelta']);
        $this->assertSame(0, $this->revisar());
    }

    public function test_si_ya_se_mando_un_adjunto_avisa_y_no_ofrece(): void
    {
        $this->contestada();
        $this->mensaje('Ahí va [Adjunto: ver en Mercado Libre]', 'negocio');
        $this->facturar();

        $this->assertSame(0, $this->revisar());
        $this->assertStringContainsString('Ya se mandó un adjunto', $this->motivo());
    }

    public function test_descartada_no_vuelve(): void
    {
        $this->contestada();
        $this->facturar();
        $this->revisar();
        $this->postJson('/mensajeria/sugerencias/'.$this->vigentes()->sole()->id.'/descartar')->assertOk();

        $this->assertSame('descartada', $this->gestionFactura()->estado);
        $this->gestionFactura()->update(['estado' => 'abierta']); // aunque se reabra
        $this->assertSame(0, $this->revisar());
    }

    public function test_con_otra_letra_no_aparece_y_la_gestion_dice_por_que(): void
    {
        $this->mensaje('quiero factura A', fecha: '2026-12-15 14:55');
        $this->contestada();
        $this->assertSame('La compra todavía no tiene venta en el CRM.', $this->motivo());

        $this->facturar(letra: 'B');
        $this->assertSame(0, $this->revisar());
        $this->assertSame('La venta tiene factura B y el comprador pide A.', $this->motivo());
    }

    public function test_una_que_falla_no_frena_a_las_demas(): void
    {
        $this->contestada();
        $this->facturar();
        $otra = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'comprador_ml_id' => '1', 'pack_id_ml' => '700', 'estado' => 'respondida']);
        $otra->mensajes()->create(['ml_id' => 'o1', 'origen' => 'comprador', 'texto' => 'factura', 'enviado_en' => now()]);
        $otra->gestiones()->create(['tipo' => 'factura', 'detalle' => 'x', 'estado' => 'abierta']);

        $veces = 0;
        $this->partialMock(SugeridorMercadoLibre::class)->shouldReceive('textoConFactura')->twice()
            ->andReturnUsing(function () use (&$veces) {
                return ++$veces === 1 ? throw new RuntimeException('x') : 'Va la factura';
            });

        $this->assertSame(['revisadas' => 2, 'creadas' => 1, 'errores' => 1], app(SugerenciasDeFactura::class)->revisar());
    }

    public function test_si_la_factura_deja_de_corresponder_explica_y_no_deja_usarla(): void
    {
        $this->contestada();
        $venta = $this->facturar();
        $this->revisar();
        NotaCreditoDebito::factory()->create(['venta_id' => $venta->id]);

        $r = $this->getJson("/mensajeria/{$this->conversacion->id}")->assertOk();
        $r->assertJsonPath('conversacion.sugerencias.0.factura_invalida', true)->assertJsonPath('conversacion.sugerencias.0.adjuntos', [])
            ->assertJsonPath('conversacion.gestiones.0.aviso', 'La factura tiene una nota de crédito: revisala antes de enviarla.');
        $this->assertStringContainsString('nota de crédito', $r->json('conversacion.sugerencias.0.aviso'));
    }

    public function test_la_bandeja_la_marca(): void
    {
        $this->contestada();
        $this->facturar();
        $lista = fn () => (bool) $this->getJson('/mensajeria/datatable?pestana=post_venta&draw=1&start=0&length=10')->assertOk()->json('data.0.factura_lista');
        $this->assertFalse($lista());

        $this->revisar();
        $this->assertTrue($lista());
    }
}
