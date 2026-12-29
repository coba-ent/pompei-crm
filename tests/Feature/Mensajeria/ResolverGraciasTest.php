<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Bot\PreparaBot;
use Tests\TestCase;

/** Spec 136, US3 — un "gracias" con la automática del área prendida no queda para responder. */
class ResolverGraciasTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararBot();
    }

    private function prenderPostventa(): void
    {
        MercadoLibreBotConfiguracion::actual()->cambiarPostventaAutomatica(true, null);
    }

    public function test_con_la_automatica_prendida_se_resuelve_sola(): void
    {
        $this->prenderPostventa();
        $this->conversacion->gestiones()->create(['tipo' => 'cambio', 'detalle' => 'x', 'estado' => 'abierta']);
        $this->mensaje('hola, cuando llega?', 'comprador', '2026-12-15 10:00');
        $this->mensaje('mañana', 'negocio', '2026-12-15 10:05');
        $this->mensaje('gracias, llegó perfecto', 'comprador', '2026-12-15 10:10');
        $this->conversacion->recalcularEstado();
        $this->conversacion->save();

        $this->evaluar();

        $c = $this->conversacion->fresh();
        $this->assertSame('resuelta', $c->estado);
        $this->assertTrue($c->resuelta_por_bot);
        $this->assertNull($c->resuelta_por);
        $this->assertSame(1, $c->gestiones()->where('estado', 'abierta')->count()); // lo anotado sigue
        $this->assertNadaEnviado();
        $this->getJson("/mensajeria/{$c->id}")->assertJsonPath('conversacion.estado_bandeja.clave', 'resuelta_bot');

        // Si vuelve a escribir, vuelve a pendiente y se va la marca.
        $this->mensaje('una cosa más', 'comprador', '2026-12-15 11:00');
        $c->recalcularEstado();
        $c->save();
        $this->assertSame('pendiente', $c->estado);
        $this->assertFalse($c->resuelta_por_bot);
    }

    public function test_un_gracias_suelto_tambien(): void
    {
        $this->prenderPostventa();
        $this->mensaje('gracias, llegó perfecto');
        $this->conversacion->recalcularEstado();
        $this->conversacion->save();

        $this->evaluar();

        $this->assertTrue($this->conversacion->fresh()->resuelta_por_bot);
    }

    public function test_con_la_automatica_apagada_queda_como_siempre(): void
    {
        $this->mensaje('gracias, llegó perfecto');
        $this->conversacion->recalcularEstado();
        $this->conversacion->save();

        $this->evaluar();

        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);
    }

    public function test_solo_adjuntos_queda_para_responder(): void
    {
        $this->prenderPostventa();
        $m = $this->mensaje('');
        $m->update(['adjuntos' => ['foto.jpg'], 'texto' => \App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO]);
        $this->conversacion->recalcularEstado();
        $this->conversacion->save();

        $this->evaluar();

        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);
    }
}
