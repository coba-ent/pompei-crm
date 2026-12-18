<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomatica;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomatica;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Bot\PreparaFactura;
use Tests\TestCase;

/**
 * Spec 132 (US2): con el modo Automático, lo que sale solo se manda una vez, por el circuito normal,
 * sin usuario y marcado como automático. Mercado Libre y la IA simulados; la cola falsa.
 */
class EnvioAutomaticoTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00'); // martes 12:00 en Argentina: en horario
        Queue::fake();
    }

    private function automatico(): void
    {
        MercadoLibreBotConfiguracion::actual()->cambiarModo(MercadoLibreBotConfiguracion::AUTOMATICO, null);
    }

    /** Como PreparaPregunta (spec 128), sin mezclar los dos traits. */
    private function prepararPregunta(): void
    {
        $this->prepararBot();
        $this->conversacion->update(['tipo' => 'pregunta', 'publicacion_id_ml' => 'MLA500', 'pack_id_ml' => null]);
    }

    private function iaPropone(array $propuesta): void
    {
        $this->iaConContenido(json_encode($propuesta + ['respuesta' => '', 'citas' => [], 'sobre' => 'producto', 'confianza' => 0.9]));
        Http::fake([
            'api.mercadolibre.com/items/MLA500/description*' => Http::response(['plain_text' => 'Cajonera con ruedas. Medidas 20x30x80.']),
            'api.mercadolibre.com/items/MLA500*' => Http::response(['id' => 'MLA500', 'title' => 'Cajonera De Baño Blanca', 'price' => 1234.5,
                'available_quantity' => 37, 'status' => 'active', 'attributes' => [['id' => 'WIDTH', 'name' => 'Ancho', 'value_name' => '20 cm']]]),
            'api.mercadolibre.com/questions/search*' => Http::response(['questions' => []]),
        ]);
    }

    private function correr(S $s): S
    {
        (new EnviarRespuestaAutomatica($s->id))->handle(app(RespuestaAutomatica::class));

        return $s->fresh();
    }

    /** Lo que deja todo envío automático bien hecho. */
    private function assertEnviadaSola(S $s): void
    {
        $this->assertSame(S::AUTO_ENVIADA, $s->automatica, (string) $s->automatica_detalle);
        $respuesta = MercadoLibreRespuestaEnviada::where('ml_sugerencia_id', $s->id)->sole();
        $this->assertNull($respuesta->usuario_id);
        $this->assertSame('exito', $respuesta->resultado);
        $this->assertTrue($this->conversacion->mensajes()->where('origen', 'negocio')->latest('id')->first()->automatica);
        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
    }

    public function test_pide_factura_sale_sola_una_vez_y_la_gestion_queda_abierta(): void
    {
        $this->prepararBot();
        $this->automatico();
        $this->simularEnvioMl();
        $this->mensaje('me pasás la factura?');

        $s = $this->evaluar();

        $this->assertSame(S::AUTO_PROGRAMADA, $s->automatica);
        // Sale apenas está la sugerencia: sin demora extra (SC-003).
        Queue::assertPushed(EnviarRespuestaAutomatica::class, fn ($job) => $job->sugerenciaId === $s->id && $job->delay === null);

        $s = $this->correr($s);
        $this->assertEnviadaSola($s);
        $this->assertCount(1, $this->escrituras());
        $this->assertSame(config('bot_mensajeria.casos.factura.textos.default'), $this->conversacion->mensajes()->latest('id')->first()->texto);
        $this->assertSame('abierta', $this->gestionFactura()->estado); // contestar sin la factura no la cierra

        $this->correr($s); // una sola vez
        $this->assertCount(1, $this->escrituras());
    }

    public function test_con_la_factura_hecha_sale_con_el_adjunto(): void
    {
        $this->prepararBot();
        $this->automatico();
        $this->simularEnvioMl();
        $this->facturar();
        $this->mensaje('me pasás la factura?');

        $s = $this->correr($this->evaluar());

        $this->assertEnviadaSola($s);
        $this->assertCount(2, $this->escrituras()); // subida del PDF y mensaje
        $this->assertSame('resuelta', $this->gestionFactura()->estado); // mandar la factura la cierra (spec 127), sin usuario
        $this->assertNull($this->gestionFactura()->cerrada_por);
    }

    public function test_indicaciones_de_entrega_y_danado_sin_foto_salen_solas(): void
    {
        $this->prepararBot();
        $this->automatico();
        $this->simularEnvioMl();

        $this->mensaje('tocar timbre 2B');
        $entrega = $this->correr($this->evaluar());
        $this->assertSame('entrega', $entrega->caso);
        $this->assertEnviadaSola($entrega);

        Carbon::setTestNow(now()->addMinutes(5));
        $this->mensaje('me llegó roto');
        $danado = $this->correr($this->evaluar());
        $this->assertSame('danado', $danado->caso);
        $this->assertEnviadaSola($danado);
        $this->assertCount(2, $this->escrituras());
    }

    public function test_la_factura_aprobada_despues_sale_sola(): void
    {
        $this->prepararBot();
        $this->automatico();
        $this->simularEnvioMl();
        $this->mensaje('me pasás la factura?');
        $this->correr($this->evaluar()); // "ya la solicitamos"

        Carbon::setTestNow(now()->addHour());
        $this->facturar();
        $this->assertSame(1, app(SugerenciasDeFactura::class)->revisar()['creadas']);
        $posterior = $this->conversacion->sugerencias()->where('origen', S::DE_FACTURA)->sole();
        $this->assertSame(S::AUTO_PROGRAMADA, $posterior->automatica);

        $posterior = $this->correr($posterior);
        $this->assertSame(S::AUTO_ENVIADA, $posterior->automatica);
        $this->assertCount(3, $this->escrituras()); // primer texto, subida y mensaje con la factura
    }

    public function test_pregunta_con_respuesta_encontrada_sale_sola_si_sigue_sin_responder(): void
    {
        $this->prepararPregunta();
        $this->automatico();
        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm de ancho.', 'citas' => [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']]]);
        Http::fake([
            'api.mercadolibre.com/questions/*' => Http::response(['status' => 'UNANSWERED']),
            'api.mercadolibre.com/answers' => Http::response(['id' => 1]),
        ]);
        $this->mensaje('¿Cuánto mide de ancho?');

        $s = $this->correr($this->evaluar());

        $this->assertEnviadaSola($s);
        $this->assertCount(1, Http::recorded(fn ($r) => str_ends_with($r->url(), '/answers') && $r->method() === 'POST'));
    }

    public function test_de_noche_con_respuesta_encontrada_sale_la_respuesta_y_no_el_aviso(): void
    {
        Carbon::setTestNow('2026-12-16 01:00:00'); // martes 22:00 en Argentina
        $this->prepararPregunta();
        $this->automatico();
        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm de ancho.', 'citas' => [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']]]);
        Http::fake([
            'api.argentinadatos.com/*' => Http::response([]),
            'api.mercadolibre.com/questions/*' => Http::response(['status' => 'UNANSWERED']),
            'api.mercadolibre.com/answers' => Http::response(['id' => 1]),
        ]);
        $this->mensaje('¿Cuánto mide de ancho?');

        $s = $this->correr($this->evaluar());

        $this->assertNull($s->fuera_horario);
        $this->assertEnviadaSola($s);
        $this->assertStringContainsString('Mide 20 cm de ancho.', $this->conversacion->mensajes()->latest('id')->first()->texto);
    }
}
