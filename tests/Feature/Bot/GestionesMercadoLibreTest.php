<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreGestion;
use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Spec 126 (T020): lo que se promete queda anotado hasta que alguien lo cierra. */
class GestionesMercadoLibreTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function tipos(): array
    {
        return MercadoLibreGestion::abiertas()->orderBy('id')->pluck('tipo')->all();
    }

    public function test_entrega_sin_saber_el_envio_queda_para_una_persona_pero_con_gestion(): void
    {
        $this->prepararBot([null]);
        $this->mensaje('no anda el timbre');

        $this->assertSame('persona', $this->evaluar()->estado);
        $this->assertSame(['entrega'], $this->tipos());
    }

    public function test_no_se_crea_con_confianza_baja_ni_en_casos_sin_gestion(): void
    {
        $this->prepararBot();
        $this->mensaje('quizas necesite factur', 'comprador', '2026-12-15 10:00');
        $this->assertSame('factura', $this->evaluar()->caso);
        $this->mensaje('hola, cuando llega?', 'comprador', '2026-12-15 11:00');
        $this->evaluar();

        $this->assertSame([], $this->tipos());
    }

    public function test_pedido_repetido_agrega_y_si_estaba_cerrada_abre_otra(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->contestarCon($this->evaluar(), false, '2026-12-15 10:05');
        $this->assertSame(['factura'], $this->tipos()); // contestar no la cierra

        $this->mensaje('¿y mi factura?', 'comprador', '2026-12-15 14:00');
        $this->assertSame('sin_accion', $this->evaluar()->estado); // el texto no se repite
        $g = MercadoLibreGestion::sole();
        $this->assertStringContainsString('necesito factura', $g->detalle);
        $this->assertStringContainsString('¿y mi factura?', $g->detalle);

        app(GestionesMercadoLibre::class)->cambiarEstado($g, 'resuelta', auth()->id());
        $this->mensaje('la factura vino mal', 'comprador', '2026-12-15 14:30');
        $this->evaluar();
        $this->assertSame(2, MercadoLibreGestion::count());
        $this->assertSame(['factura'], $this->tipos());

        // Reabrir la vieja con otra abierta del mismo tipo no se puede.
        $this->expectException(DomainException::class);
        app(GestionesMercadoLibre::class)->cambiarEstado($g, 'abierta', auth()->id());
    }

    public function test_resolver_y_reabrir(): void
    {
        $this->prepararBot();
        $this->mensaje('pueden mandarlo bien embalado');
        $this->evaluar();
        $g = MercadoLibreGestion::sole();

        app(GestionesMercadoLibre::class)->cambiarEstado($g, 'resuelta', auth()->id());
        $this->assertSame([auth()->id(), 'resuelta'], [$g->fresh()->cerrada_por, $g->fresh()->estado]);

        app(GestionesMercadoLibre::class)->cambiarEstado($g, 'abierta', auth()->id());
        $this->assertSame([null, null, 'abierta'], [$g->fresh()->cerrada_por, $g->fresh()->cerrada_en, $g->fresh()->estado]);
    }
}
