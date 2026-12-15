<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreMensaje;
use App\Services\MercadoLibre\Bot\ContextoReal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Spec 126 (T008): el contexto que ve el bot sale de los datos reales. */
class ContextoRealTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function armar(bool $aMano = false): ?array
    {
        return app(ContextoReal::class)->armar($this->conversacion->fresh(), $aMano);
    }

    public function test_tanda_con_adjunto_previos_y_foto_previa(): void
    {
        $this->prepararBot();
        $this->mensaje(' [Adjunto: ver en Mercado Libre]', 'comprador', '2026-12-12 10:00');
        $this->mensaje('Hola', 'negocio', '2026-12-12 11:00');
        $a = $this->mensaje('Llegó roto [Adjunto: ver en Mercado Libre]', 'comprador', '2026-12-15 14:50');
        $b = $this->mensaje('el vidrio', 'comprador', '2026-12-15 14:52');

        $r = $this->armar();

        $this->assertSame("Llegó roto\nel vidrio", $r['tanda']->texto());
        $this->assertTrue($r['tanda']->tieneAdjunto());
        $this->assertTrue($r['contexto']->fotoPrevia);
        $this->assertCount(2, $r['contexto']->previos);
        $this->assertFalse($r['contexto']->humanoReciente); // contestó hace tres días
        $this->assertSame([$a->id, $b->id], $r['mensaje_ids']);
    }

    public function test_sin_mensaje_del_comprador_al_final_no_hay_nada_que_decidir(): void
    {
        $this->prepararBot();
        $this->mensaje('factura', 'comprador', '2026-12-15 14:00');
        $this->mensaje('Ahí va', 'negocio', '2026-12-15 14:10');

        $this->assertNull($this->armar());
    }

    public static function envios(): array
    {
        return [
            'flex' => [[['self_service', 'shipped']], 'cadeteria', 'en camino'],
            'mercado envíos' => [[['xd_drop_off', 'ready_to_ship']], 'mercado_envios', 'listo para despachar'],
            'otro tipo' => [[['custom', 'pending']], null, 'en preparación'],
            'mezcla' => [[['self_service', 'shipped'], ['drop_off', 'pending']], null, null],
            'entregado' => [[['self_service', 'delivered']], 'cadeteria', null],
            'falla' => [[null], null, null],
            'sin órdenes' => [[], null, null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('envios')]
    public function test_tipo_y_estado_del_envio(array $envios, ?string $tipo, ?string $estado): void
    {
        $this->prepararBot($envios);
        $this->mensaje('hola');

        $r = $this->armar();

        $this->assertSame($tipo, $r['contexto']->envio);
        $this->assertSame($estado, $r['estado_envio']);
    }

    public function test_botiquin_solo_si_todos_los_productos_lo_son(): void
    {
        $dos = [['self_service', 'shipped'], ['self_service', 'shipped']];
        $this->prepararBot($dos, ['Botiquín 60', 'BOTIQUIN con espejo']);
        $this->mensaje('hola');
        $this->assertTrue($this->armar()['contexto']->botiquin);

        $this->conversacion->ordenesDelPack()->last()->items()->update(['titulo' => 'Grifería FV']);
        $this->assertFalse($this->armar()['contexto']->botiquin);

        $this->conversacion->ordenesDelPack()->each(fn ($o) => $o->items()->delete());
        $this->assertNull($this->armar()['contexto']->botiquin);
    }

    public function test_contestar_con_la_sugerencia_no_cuenta_como_persona_pero_editarla_si(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $s = $this->evaluar();
        $this->contestarCon($s, false, '2026-12-15 10:05');
        $this->mensaje('no anda el timbre', 'comprador', '2026-12-15 11:00');

        $c = $this->armar()['contexto'];
        $this->assertFalse($c->humanoReciente);
        $this->assertSame(['factura'], $c->atendidos);

        MercadoLibreMensaje::where('origen', 'negocio')->update(['texto' => 'Otra cosa que escribió una persona']);
        $this->assertTrue($this->armar()['contexto']->humanoReciente);

        // Pedida a mano: no aplican persona reciente ni ya atendido (FR-011).
        $c = $this->armar(aMano: true)['contexto'];
        $this->assertFalse($c->humanoReciente);
        $this->assertSame([], $c->atendidos);
    }

    public function test_derivada_por_riesgo_hasta_que_se_descarta(): void
    {
        $this->prepararBot();
        $this->mensaje('me mandaron blanco', 'comprador', '2026-12-15 10:00');
        $s = $this->evaluar();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 14:00');

        $this->assertTrue($this->armar()['contexto']->derivada);
        $this->assertFalse($this->armar(aMano: true)['contexto']->derivada);

        $s->update(['descartada_en' => now()]);
        $this->assertFalse($this->armar()['contexto']->derivada);
    }

    /** Spec 127: la respuesta del bot con factura se guarda con la leyenda del adjunto. */
    public function test_la_respuesta_del_bot_con_adjunto_no_cuenta_como_de_una_persona(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', fecha: '2026-12-15 14:00');
        $this->contestarCon($this->evaluar(), fecha: '2026-12-15 14:05');
        $enviado = MercadoLibreMensaje::where('origen', 'negocio')->sole();
        $enviado->update(['texto' => $enviado->texto.' [Adjunto: ver en Mercado Libre]']);
        $this->mensaje('gracias, cuando llega?', fecha: '2026-12-15 14:40');

        $this->assertFalse($this->armar()['contexto']->humanoReciente);
    }
}
