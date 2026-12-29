<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomaticaPostventa;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\SugerenciasDeFactura;
use App\Services\MercadoLibre\Mensajeria\NotificacionesMensajes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Spec 135 (US2): con el general y el caso prendidos, la sugerencia de post-venta sale sola una vez, por el
 * circuito normal, sin usuario y marcada como automática; con la factura aprobada va el PDF.
 */
class EnvioPostventaAutomaticaTest extends TestCase
{
    use PreparaPostventaAutomatica, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-15 15:00:00');
        Queue::fake();
        $this->prepararBot();
        $this->simularMl();
        $this->prenderPostventa('danado', 'factura', 'cuando_llega');
        Carbon::setTestNow(now()->addMinute());
    }

    private function assertEnviadaSola(S $s): void
    {
        $this->assertSame(S::AUTO_ENVIADA, $s->automatica, (string) $s->automatica_detalle);
        $respuesta = MercadoLibreRespuestaEnviada::where('ml_sugerencia_id', $s->id)->sole();
        $this->assertNull($respuesta->usuario_id);
        $this->assertSame('exito', $respuesta->resultado);
        $this->assertTrue($this->conversacion->mensajes()->where('origen', 'negocio')->latest('id')->first()->automatica);
        $this->assertSame('respondida', $this->conversacion->fresh()->estado);
    }

    public function test_sale_sola_una_sola_vez(): void
    {
        $this->mensaje('me llegó roto el espejo');
        $s = $this->evaluar();

        $this->assertSame([S::LISTA, S::AUTO_PROGRAMADA], [$s->estado, $s->automatica]);
        Queue::assertPushed(EnviarRespuestaAutomaticaPostventa::class, fn ($job) => $job->sugerenciaId === $s->id && $job->delay === null);

        $s = $this->correr($s);
        $this->assertEnviadaSola($s);
        $this->assertCount(1, $this->mensajesEnviados());
        $this->assertStringContainsString('Lamentamos mucho', (string) $this->mensajesEnviados()[0]['text']);

        $this->correr($s); // una sola vez
        $this->assertCount(1, $this->mensajesEnviados());
        // La gestión del cambio la sigue resolviendo una persona.
        $this->assertSame(MercadoLibreGestion::ABIERTA, $this->conversacion->gestiones()->where('tipo', 'cambio')->sole()->estado);
    }

    public function test_con_la_factura_aprobada_va_el_pdf_y_resuelve_la_gestion(): void
    {
        $this->facturar();
        $this->mensaje('necesito la factura');

        $s = $this->correr($this->evaluar());

        $this->assertEnviadaSola($s);
        $this->assertNotNull(collect($this->escrituras())->first(fn ($r) => str_contains($r->url(), '/messages/attachments')));
        $this->assertSame(MercadoLibreGestion::RESUELTA, $this->gestionFactura()->estado);
        $this->assertNull($this->gestionFactura()->cerrada_por);
    }

    public function test_sin_factura_va_el_texto_de_48_horas_y_despues_la_factura_sola(): void
    {
        $this->mensaje('necesito la factura');
        $s = $this->correr($this->evaluar());
        $this->assertEnviadaSola($s);
        $this->assertStringContainsString('48 horas', (string) $this->mensajesEnviados()[0]['text']);

        Carbon::setTestNow(now()->addHour());
        $this->facturar();
        app(SugerenciasDeFactura::class)->revisar();
        $posterior = $this->conversacion->sugerencias()->where('origen', S::DE_FACTURA)->sole();
        $this->assertSame(S::AUTO_PROGRAMADA, $posterior->automatica);

        $posterior = $this->correr($posterior);
        $this->assertSame(S::AUTO_ENVIADA, $posterior->automatica, (string) $posterior->automatica_detalle);
        $this->assertCount(2, $this->mensajesEnviados());
        $this->assertSame(MercadoLibreGestion::RESUELTA, $this->gestionFactura()->estado);
    }

    public function test_de_noche_sale_igual(): void
    {
        Carbon::setTestNow('2026-12-16 04:00:00'); // 01:00 en Argentina
        \App\Models\Integraciones\MercadoLibreCuenta::query()->update(['token_expira_en' => now()->addHours(3)]);
        $this->mensaje('cuando llega mi pedido?');

        $this->assertEnviadaSola($this->correr($this->evaluar()));
    }

    public function test_no_deja_aviso_en_la_campanita(): void
    {
        $this->mensaje('me llegó roto');
        $this->correr($this->evaluar());

        $items = app(NotificacionesMensajes::class)->para((int) auth()->id())['items'];
        $this->assertSame([], array_values(array_filter($items, fn ($i) => $i['conversacion'] === $this->conversacion->id)));
    }
}
