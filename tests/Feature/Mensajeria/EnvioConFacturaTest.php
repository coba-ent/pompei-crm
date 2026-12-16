<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Models\NotaCreditoDebito;
use App\Models\Venta;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Bot\PreparaFactura;
use Tests\TestCase;

/** Spec 127 (T011, T017, T020): la factura viaja con el mensaje, una vez, y sólo si corresponde. */
class EnvioConFacturaTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    private MercadoLibreSugerencia $s;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function conSugerencia(int $ordenes = 1, bool $agente = false): void
    {
        $this->prepararBot(array_fill(0, $ordenes, ['self_service', 'shipped']));
        for ($i = 0; $i < $ordenes; $i++) {
            $this->facturar($i);
        }
        $this->simularEnvioMl($agente);
        $this->mensaje('me pasás la factura?', fecha: '2026-12-15 14:50');
        $this->s = $this->evaluar();
    }

    private function conPosterior(): void
    {
        $this->prepararBot();
        $this->simularEnvioMl();
        $this->mensaje('me pasás la factura?', fecha: '2026-12-15 14:50');
        $this->contestarCon($this->evaluar());
        $this->conversacion->update(['estado' => 'respondida']);
        $this->facturar();
        app(SugerenciasDeFactura::class)->revisar();
        $this->s = $this->conversacion->sugerencias()->vigentes()->sole();
    }

    private function enviar(array $datos = [])
    {
        return $this->postJson("/mensajeria/{$this->conversacion->id}/responder", $datos + [
            'texto' => $this->s->texto_sugerido, 'sugerencia_id' => $this->s->id, 'adjuntar_factura' => 1,
        ]);
    }

    public static function rutas(): array
    {
        return ['estándar' => [false, '/sellers/1?tag=post_sale'], 'agente' => [true, '/conversations/post_sale_agent']];
    }

    #[DataProvider('rutas')]
    public function test_sube_la_factura_la_manda_en_un_mensaje_y_cierra_el_pedido(bool $agente, string $ruta): void
    {
        $this->conSugerencia(agente: $agente);
        $this->assertSame('abierta', $this->gestionFactura()->estado);

        $this->enviar()->assertOk();

        $this->assertCount(2, $this->escrituras());
        [$subida, $mensaje] = $this->escrituras();
        $this->assertStringContainsString('/messages/attachments?tag=post_sale&site_id=MLA', $subida->url());
        $this->assertTrue($subida->isMultipart());
        $this->assertStringContainsString('filename="Factura-B-0001-00000001.pdf"', $subida->body());
        $this->assertStringContainsString('%PDF', $subida->body());
        $this->assertStringContainsString($ruta, $mensaje->url());
        $this->assertCount(1, $mensaje['attachments']);
        $this->assertStringStartsWith('adj-', $mensaje['attachments'][0]);

        $g = $this->gestionFactura();
        $this->assertSame(['resuelta', auth()->id()], [$g->estado, $g->cerrada_por]);
        $r = MercadoLibreRespuestaEnviada::sole();
        $this->assertEquals([['comprobante_id' => $this->s->idsAdjuntos()[0], 'ml_adjunto_id' => $mensaje['attachments'][0]]], $r->adjuntos);
        $this->assertSame([false, false], [$r->posterior, $r->sugerencia_editada]);

        // En el chat queda como cualquier adjunto, y volver a tocar enviar no manda otra.
        $archivo = $this->getJson("/mensajeria/{$this->conversacion->id}")->json('conversacion.mensajes.1.archivos.0');
        $this->assertSame(['Factura-B-0001-00000001.pdf', 'pdf'], [$archivo['nombre'], $archivo['clase']]);
        $this->enviar()->assertStatus(422);
        $this->assertCount(2, $this->escrituras());
    }

    public function test_dos_ventas_dos_archivos_un_mensaje(): void
    {
        $this->conSugerencia(2);
        $this->assertSame(config('bot_mensajeria.casos.factura.textos.con_facturas'), $this->s->texto_sugerido);

        $this->enviar()->assertOk();
        $this->assertCount(3, $this->escrituras());
        $this->assertCount(2, $this->escrituras()[2]['attachments']);
    }

    public function test_factura_quitada_sale_solo_el_texto(): void
    {
        $this->conSugerencia();
        $this->enviar(['adjuntar_factura' => 0])->assertOk();

        $this->assertCount(1, $this->escrituras());
        $this->assertArrayNotHasKey('attachments', $this->escrituras()[0]->data());
        $this->assertSame('abierta', $this->gestionFactura()->estado);
        $this->assertTrue(MercadoLibreRespuestaEnviada::sole()->sugerencia_editada);
    }

    public function test_si_no_se_puede_subir_no_sale_nada_y_se_puede_reintentar(): void
    {
        $this->conSugerencia();
        $this->fallaSubida = true;
        $this->assertStringContainsString('No se pudo adjuntar la factura, no se envió nada', $this->enviar()->assertStatus(422)->json('message'));
        $this->assertCount(1, $this->escrituras());
        $this->assertDatabaseCount('ml_respuestas_enviadas', 0);

        $this->fallaSubida = false;
        $this->fallaMensaje = true;
        $this->enviar()->assertStatus(422);
        $this->assertSame('abierta', $this->gestionFactura()->estado);
        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);

        $this->fallaMensaje = false;
        $this->enviar()->assertOk();
    }

    public function test_nota_de_credito_entre_sugerir_y_enviar(): void
    {
        $this->conSugerencia();
        NotaCreditoDebito::factory()->create(['venta_id' => Venta::sole()->id]);

        $this->enviar()->assertStatus(422)->assertJsonPath('message', 'No se envió: La factura tiene una nota de crédito: revisala antes de enviarla.');
        $this->assertNadaEnviado();
    }

    public function test_no_se_puede_adjuntar_sin_una_sugerencia_propia_con_factura(): void
    {
        $this->conSugerencia();
        $otra = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'comprador_ml_id' => '5', 'pack_id_ml' => '999', 'estado' => 'pendiente']);
        $otra->mensajes()->create(['ml_id' => 'otro', 'origen' => 'comprador', 'texto' => 'factura', 'enviado_en' => now()]);

        $this->postJson("/mensajeria/{$otra->id}/responder", ['texto' => 'x', 'sugerencia_id' => $this->s->id, 'adjuntar_factura' => 1])->assertStatus(422);
        // Sin sugerencia, sólo si la venta de esa conversación está facturada.
        $this->postJson("/mensajeria/{$otra->id}/responder", ['texto' => 'x', 'adjuntar_factura' => 1])->assertStatus(422)
            ->assertJsonPath('message', 'No se envió: la venta no tiene una factura aprobada.');
        $this->assertNull($this->getJson("/mensajeria/{$otra->id}")->json('conversacion.factura'));
        $this->get("/mensajeria/{$otra->id}/factura/{$this->s->idsAdjuntos()[0]}")->assertNotFound();
        $this->assertNadaEnviado();
    }

    /** La adjunta una persona, con el texto que quiera y sin que el comprador la haya pedido. */
    public function test_factura_adjuntada_a_mano(): void
    {
        $this->prepararBot();
        $venta = $this->facturar();
        $this->simularEnvioMl();
        $this->mensaje('hola, ya me llegó', fecha: '2026-12-15 14:50');
        $aMano = fn (string $texto) => $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => $texto, 'adjuntar_factura' => 1]);
        $factura = fn () => $this->getJson("/mensajeria/{$this->conversacion->id}")->json('conversacion.factura');

        $this->assertSame('Factura B 0001-00000001', $factura()['adjuntos'][0]['etiqueta']);
        $this->assertSame([null, false], [$factura()['aviso'], $factura()['ya_enviada']]);
        $this->get($factura()['adjuntos'][0]['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Ya contestada sin la factura: se puede mandar igual, una sola vez.
        $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => '¡Qué bueno!'])->assertOk();
        $aMano('Te dejo la factura.')->assertOk();
        $envio = $this->escrituras()[2];
        $this->assertSame('Te dejo la factura.', $envio['text']);
        $this->assertCount(1, $envio['attachments']);
        $r = MercadoLibreRespuestaEnviada::latest('id')->first();
        $this->assertSame([true, $venta->comprobanteFiscal->id, null], [$r->posterior, $r->adjuntos[0]['comprobante_id'], $r->ml_sugerencia_id]);

        $this->assertNull($factura());
        $aMano('otra vez')->assertStatus(422)->assertJsonPath('message', 'La factura ya se le mandó al comprador.');
        $this->assertCount(3, $this->escrituras());

        // Vuelve a escribir: se puede mandar de nuevo, sabiendo que ya se mandó.
        Carbon::setTestNow('2026-12-15 16:00:00');
        $this->mensaje('no la encuentro', fecha: '2026-12-15 15:55');
        $this->conversacion->fresh()->update(['estado' => 'pendiente']);
        $this->assertTrue($factura()['ya_enviada']);
        $aMano('Acá va de nuevo.')->assertOk();
    }

    /** Lo que frena al bot no frena a la persona: se le avisa. */
    public function test_a_mano_las_dudas_se_avisan(): void
    {
        $this->prepararBot();
        $this->facturar();
        $this->simularEnvioMl();
        $this->mensaje('necesito factura A', fecha: '2026-12-15 14:50');

        $this->assertSame('La venta tiene factura B y el comprador pide A.', $this->getJson("/mensajeria/{$this->conversacion->id}")->json('conversacion.factura.aviso'));
        $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => 'Va la B', 'adjuntar_factura' => 1])->assertOk();
    }

    public function test_sin_factura_aprobada_no_se_ofrece(): void
    {
        $this->prepararBot();
        $this->facturar(estado: 'pendiente');
        $this->mensaje('hola', fecha: '2026-12-15 14:50');
        $this->assertNull($this->getJson("/mensajeria/{$this->conversacion->id}")->json('conversacion.factura'));
    }

    public function test_mientras_se_envia_otro_envio_se_rechaza(): void
    {
        $this->conSugerencia();
        $candado = Cache::lock("ml:responder:{$this->conversacion->id}", 60);
        $candado->get();
        $this->enviar()->assertStatus(409);
        $this->assertNadaEnviado();

        $candado->release();
        $this->enviar()->assertOk();
    }

    public function test_posterior_se_envia_en_una_conversacion_respondida_y_una_sola_vez(): void
    {
        $this->conPosterior();
        $this->enviar(['sugerencia_id' => null, 'adjuntar_factura' => 0])->assertStatus(422)->assertJsonPath('message', 'Esta conversación ya fue respondida.');
        $this->enviar(['adjuntar_factura' => 0])->assertStatus(422);
        $this->assertNadaEnviado();

        $this->enviar()->assertOk();
        $this->assertTrue(MercadoLibreRespuestaEnviada::latest('id')->first()->posterior);
        $this->assertSame('resuelta', $this->gestionFactura()->estado);

        $this->enviar()->assertStatus(422);
        $this->assertCount(2, $this->escrituras());

        // La vuelve a pedir: ya se le mandó, lo ve una persona.
        $this->conversacion->gestiones()->create(['tipo' => 'factura', 'detalle' => 'otra vez', 'estado' => 'abierta']);
        $revision = app(SugerenciasDeFactura::class);
        $this->assertSame(0, $revision->revisar()['creadas']);
        $this->assertStringContainsString('Ya se le mandó', $revision->motivo($this->gestionFactura()));
    }
}
