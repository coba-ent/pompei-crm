<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\InformeSugerencias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Spec 126 (T030): medir las sugerencias con mensajes reales. */
class BotInformeTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function sugerencia(string $resultado, array $extra = []): MercadoLibreSugerencia
    {
        $n = ++$this->n;
        $c = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'comprador_ml_id' => (string) $n, 'pack_id_ml' => (string) $n, 'estado' => 'pendiente']);
        $m = MercadoLibreMensaje::create(['ml_conversacion_id' => $c->id, 'ml_id' => "c{$n}", 'origen' => 'comprador', 'texto' => "TEXTO-COMPRADOR-{$n}", 'enviado_en' => now()]);
        $s = MercadoLibreSugerencia::create($extra + [
            'ml_mensaje_id' => $m->id, 'estado' => 'lista', 'modo' => 'automatico', 'caso' => 'factura', 'texto_sugerido' => 'TEXTO-BOT', 'costo_usd' => 0.001,
            'descartada_en' => $resultado === 'descartada' ? now() : null,
        ]);

        if (in_array($resultado, ['sin_cambios', 'con_cambios', 'sin_usar'], true)) {
            MercadoLibreMensaje::create(['ml_conversacion_id' => $c->id, 'ml_id' => "n{$n}", 'origen' => 'negocio', 'texto' => "TEXTO-NEGOCIO-{$n}", 'enviado_en' => now()->addMinute()]);
        }
        if (in_array($resultado, ['sin_cambios', 'con_cambios'], true)) {
            MercadoLibreRespuestaEnviada::create([
                'ml_mensaje_id' => $m->id, 'texto_enviado' => "TEXTO-NEGOCIO-{$n}", 'usuario_id' => auth()->id(), 'enviado_en' => now(), 'resultado' => 'exito',
                'ml_sugerencia_id' => $s->id, 'sugerencia_editada' => $resultado === 'con_cambios',
            ]);
        }

        return $s;
    }

    private function varias(string $resultado, int $cuantas): void
    {
        for ($i = 0; $i < $cuantas; $i++) {
            $this->sugerencia($resultado);
        }
    }

    private function informe(): array
    {
        return app(InformeSugerencias::class)->armar(now()->subDay(), now()->addDay());
    }

    public function test_cada_resultado_y_lo_que_no_cuenta(): void
    {
        foreach (InformeSugerencias::RESULTADOS as $r) {
            $this->sugerencia($r);
        }
        $this->sugerencia('sin_cambios', ['reemplazada_en' => now()]);
        $this->sugerencia('sin_cambios', ['pedida_por' => auth()->id()]);
        $this->sugerencia('pendiente', ['estado' => 'persona', 'modo' => 'persona', 'caso' => null]);
        $this->sugerencia('pendiente', ['estado' => 'sin_accion', 'modo' => 'no_contesta', 'caso' => null]);
        $this->sugerencia('pendiente', ['estado' => 'error', 'modo' => null, 'caso' => null]);

        $r = $this->informe();

        $this->assertSame(array_fill_keys(InformeSugerencias::RESULTADOS, 1), array_intersect_key($r['casos']['factura'], array_flip(InformeSugerencias::RESULTADOS)));
        $this->assertSame([['queja' => 1], 1, 1, 1], [$r['persona'], $r['sin_accion'], $r['errores'], $r['a_mano']]);
        $this->assertEqualsWithDelta(0.010, $r['costo_usd'], 0.00001); // todas se pagaron
    }

    public function test_criterio_en_el_borde(): void
    {
        $this->varias('sin_cambios', 14);
        $this->varias('sin_usar', 5);
        $this->assertSame('faltan envíos', $this->informe()['casos']['factura']['falta']);

        $this->varias('sin_cambios', 1); // 15 de 15
        $this->assertNull($this->informe()['casos']['factura']['falta']);

        $this->varias('con_cambios', 1); // 15 de 16 = 93,75 %
        $this->assertSame('muchas con cambios', $this->informe()['casos']['factura']['falta']);

        $this->varias('sin_cambios', 4); // 19 de 20 = 95 %
        $this->assertNull($this->informe()['casos']['factura']['falta']);

        $this->varias('descartada', 1);
        $this->assertSame('1 descartada', $this->informe()['casos']['factura']['falta']);
    }

    public function test_sin_detalle_no_muestra_textos_y_con_detalle_si(): void
    {
        $this->varias('con_cambios', 1);

        Artisan::call('mensajeria:bot-informe');
        $this->assertStringNotContainsString('TEXTO-', Artisan::output());

        Artisan::call('mensajeria:bot-informe', ['--detalle' => true]);
        $salida = Artisan::output();
        foreach (['TEXTO-COMPRADOR-1', 'TEXTO-BOT', 'TEXTO-NEGOCIO-1'] as $t) {
            $this->assertStringContainsString($t, $salida);
        }
    }

    public function test_periodo_vacio_fecha_y_caso_invalidos(): void
    {
        $this->artisan('mensajeria:bot-informe')->expectsOutput('No hay sugerencias en este período.')->assertSuccessful();
        $this->artisan('mensajeria:bot-informe', ['--desde' => '2026-13-40'])->expectsOutput('Las fechas van como AAAA-MM-DD.')->assertFailed();
        $this->artisan('mensajeria:bot-informe', ['--caso' => 'inventado'])->assertFailed();

        $this->varias('pendiente', 1);
        $this->artisan('mensajeria:bot-informe', ['--desde' => '2026-12-01', '--hasta' => '2026-12-14'])
            ->expectsOutput('No hay sugerencias en este período.')->assertSuccessful();
    }

    public function test_las_preguntas_de_publicaciones_se_cuentan_aparte_y_nunca_estan_listas_para_automatico(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->sugerencia('sin_cambios', ['caso' => 'pregunta', 'modo' => 'sugerencia']);
        }
        $this->sugerencia('pendiente', ['caso' => 'pregunta', 'estado' => 'persona', 'modo' => 'persona', 'fuentes' => [['dato' => 'x']]]);
        $this->sugerencia('pendiente', ['caso' => 'pregunta', 'estado' => 'persona', 'modo' => 'persona']);

        $r = $this->informe();
        $this->assertSame('la contesta una persona', $r['casos']['pregunta']['falta']);
        $this->assertEquals(['dato útil' => 1, 'sin respuesta' => 1], $r['preguntas']);
        $this->assertSame([], $r['persona']);

        $this->artisan('mensajeria:bot-informe', ['--caso' => 'pregunta'])->assertSuccessful();
    }

    public function test_separa_con_factura_y_las_posteriores_no_cuentan(): void
    {
        $this->varias('sin_cambios', 15);
        $this->sugerencia('con_cambios', ['adjuntos' => [1]]);
        $this->sugerencia('descartada', ['adjuntos' => [2], 'origen' => 'factura_posterior']);
        $this->sugerencia('pendiente', ['adjuntos' => [3], 'origen' => 'factura_posterior']);

        $r = $this->informe();
        $this->assertSame([15, 1], [$r['casos']['factura']['total'], $r['casos']['factura'.InformeSugerencias::CON_FACTURA]['total']]);
        $this->assertNull($r['casos']['factura']['falta']);
        $this->assertEquals(['total' => 2, 'descartadas' => 1, 'sin enviar' => 1], $r['posteriores']);

        Artisan::call('mensajeria:bot-informe');
        $salida = Artisan::output();
        $this->assertStringContainsString('(con factura)', $salida);
        $this->assertStringContainsString('Facturas aprobadas después del pedido: 2 (descartadas 1, sin enviar 1)', $salida);
    }
}
