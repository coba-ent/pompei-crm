<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\InformeSugerencias;
use App\Services\MercadoLibre\Bot\JuezSugerencias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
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

    private function informe(bool $conJuez = false): array
    {
        return app(InformeSugerencias::class)->armar(now()->subDay(), now()->addDay(), null, $conJuez ? app(JuezSugerencias::class) : null);
    }

    /** La IA del juez contesta siempre lo mismo. */
    private function juez(bool $veredicto, string $clave = 'buena'): void
    {
        config(['bot_mensajeria.ia.api_key' => 'clave-de-prueba']);
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => json_encode([$clave => $veredicto, 'motivo' => 'MOTIVO-JUEZ'])]]],
            'usage' => ['cost' => 0.0001],
        ])]);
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
        $this->juez(false);
        $this->varias('sin_cambios', 14);
        $this->varias('pendiente', 5); // sin respuesta todavía: no se miden
        $this->assertSame('faltan casos', $this->informe(true)['casos']['factura']['falta']);

        $this->varias('sin_cambios', 1); // 15 de 15
        $this->assertNull($this->informe(true)['casos']['factura']['falta']);

        $this->varias('con_cambios', 1); // el juez dice que no era lo mismo: 15 de 16 = 93,75 %
        $this->assertSame('muchas malas', $this->informe(true)['casos']['factura']['falta']);

        $this->varias('sin_cambios', 4); // 19 de 20 = 95 %
        $this->assertNull($this->informe(true)['casos']['factura']['falta']);

        $this->varias('descartada', 1);
        $this->assertSame('1 descartada', $this->informe(true)['casos']['factura']['falta']);
    }

    public function test_lo_contestado_desde_mercado_libre_cuenta_si_dice_lo_mismo(): void
    {
        $this->varias('sin_cambios', 5);
        $this->varias('sin_usar', 10); // la persona contestó desde ML, no desde el CRM

        $sinJuez = $this->informe()['casos']['factura'];
        $this->assertSame([5, 0, 10, 'faltan casos'], [$sinJuez['buenas'], $sinJuez['malas'], $sinJuez['sin_juzgar'], $sinJuez['falta']]);

        $this->juez(true);
        $r = $this->informe(true);
        $f = $r['casos']['factura'];
        $this->assertSame([15, 0, 0, 1.0, null], [$f['buenas'], $f['malas'], $f['sin_juzgar'], $f['proporcion'], $f['falta']]);
        $this->assertEqualsWithDelta(0.001, $r['costo_juez'], 0.00001); // sólo se juzgan las 10 que no salieron tal cual
        Http::assertSentCount(10);
    }

    public function test_juzga_si_hacia_falta_una_persona(): void
    {
        $this->sugerencia('sin_usar', ['estado' => 'persona', 'modo' => 'persona', 'caso' => 'garantia', 'texto_sugerido' => null, 'motivo' => 'IA: garantia']);
        $this->sugerencia('pendiente', ['estado' => 'persona', 'modo' => 'persona', 'caso' => null, 'texto_sugerido' => null, 'motivo' => 'queja']);

        $this->assertEquals(['garantia' => ['total' => 1, 'bien' => 0, 'mal' => 0, 'sin_juzgar' => 1], 'queja' => ['total' => 1, 'bien' => 0, 'mal' => 0, 'sin_juzgar' => 1]], $this->informe()['derivadas']);

        $this->juez(true, 'bien');
        $r = $this->informe(true);
        $this->assertSame([1, 1], [$r['derivadas']['garantia']['bien'], $r['derivadas']['queja']['bien']]);
        Http::assertSent(fn ($req) => str_contains($req['messages'][0]['content'], '¿Cuándo llega?') // le pasa los casos simples
            && ! str_contains($req['messages'][0]['content'], 'Garantía:')                            // y no los de persona
            && str_contains($req['messages'][1]['content'], 'TEXTO-NEGOCIO-1'));                     // con lo que contestó la persona
    }

    public function test_si_la_ia_falla_queda_sin_juzgar(): void
    {
        config(['bot_mensajeria.ia.api_key' => 'clave-de-prueba']);
        Http::fake(['*' => Http::response('caído', 500)]);
        $this->varias('sin_usar', 2);

        $f = $this->informe(true)['casos']['factura'];
        $this->assertSame([0, 0, 2, null], [$f['buenas'], $f['malas'], $f['sin_juzgar'], $f['proporcion']]);
    }

    public function test_la_tanda_del_comprador_y_las_respuestas_seguidas_van_juntas_al_juez(): void
    {
        $this->juez(true);
        $s = $this->sugerencia('sin_usar');
        MercadoLibreMensaje::create(['ml_conversacion_id' => $s->ml_conversacion_id, 'ml_id' => 'previo', 'origen' => 'comprador', 'texto' => 'PRIMERO-DE-LA-TANDA', 'enviado_en' => now()->subMinute()]);
        MercadoLibreMensaje::create(['ml_conversacion_id' => $s->ml_conversacion_id, 'ml_id' => 'adj', 'origen' => 'negocio', 'texto' => '[Adjunto: ver en Mercado Libre]', 'enviado_en' => now()->addMinutes(2)]);

        $this->informe(true);
        Http::assertSent(fn ($req) => str_contains($req['messages'][1]['content'], "PRIMERO-DE-LA-TANDA\nTEXTO-COMPRADOR-1")
            && str_contains($req['messages'][1]['content'], 'TEXTO-NEGOCIO-1 / [Adjunto: ver en Mercado Libre]'));
    }

    public function test_sin_detalle_no_muestra_textos_y_con_detalle_si(): void
    {
        $this->juez(false);
        $this->varias('con_cambios', 1);

        Artisan::call('mensajeria:bot-informe');
        $this->assertStringNotContainsString('TEXTO-', Artisan::output());

        Artisan::call('mensajeria:bot-informe', ['--detalle' => true]);
        $salida = Artisan::output();
        foreach (['TEXTO-COMPRADOR-1', 'TEXTO-BOT', 'TEXTO-NEGOCIO-1', 'MAL: MOTIVO-JUEZ'] as $t) {
            $this->assertStringContainsString($t, $salida);
        }

        Artisan::call('mensajeria:bot-informe', ['--sin-ia' => true]);
        $this->assertStringContainsString('Sin juez de IA (--sin-ia)', Artisan::output());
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

    public function test_la_respuesta_fuera_de_horario_va_en_su_linea_y_no_en_el_criterio(): void
    {
        $estados = ['enviada', 'enviada', 'simulada', 'no_hizo_falta', 'en_horario', 'tope', 'repetida', 'fallida', 'programada'];
        foreach ($estados as $estado) {
            $s = $this->sugerencia('pendiente', ['estado' => 'persona', 'modo' => 'persona', 'caso' => 'pregunta', 'texto_sugerido' => null,
                'fuera_horario' => $estado, 'fuera_horario_en' => now()]);
        }
        // Uno de los que recibió la automática volvió a preguntar al día siguiente.
        $primera = MercadoLibreSugerencia::where('fuera_horario', 'enviada')->first();
        MercadoLibreMensaje::create(['ml_conversacion_id' => $primera->ml_conversacion_id, 'ml_id' => 'volvio', 'origen' => 'comprador', 'texto' => 'otra', 'enviado_en' => now()->addDay()]);

        $r = $this->informe();
        $this->assertEquals(['enviada' => 2, 'simulada' => 1, 'no_hizo_falta' => 1, 'en_horario' => 1, 'tope' => 1, 'repetida' => 1, 'fallida' => 1, 'volvieron' => 1], $r['fuera_horario']);
        $this->assertSame([], $r['casos']);

        Artisan::call('mensajeria:bot-informe');
        $this->assertStringContainsString('Fuera de horario: enviadas 2 · habrían salido 1 · no hizo falta 1 · ya en horario 1 · por tope 1 · repetidas 1 · fallidas 1 · volvieron a preguntar 1 de 2 (7 días)', Artisan::output());
    }

    // ---- Spec 133 ----

    public function test_las_preguntas_automaticas_van_en_su_linea_con_los_que_volvieron_a_escribir(): void
    {
        foreach (['enviada', 'enviada', 'no_hizo_falta', 'tope', 'fallida', 'programada'] as $estado) {
            $this->sugerencia('sin_cambios', ['caso' => 'pregunta', 'modo' => 'sugerencia', 'automatica' => $estado, 'automatica_en' => now()]);
        }
        $primera = MercadoLibreSugerencia::where('automatica', 'enviada')->first();
        MercadoLibreMensaje::create(['ml_conversacion_id' => $primera->ml_conversacion_id, 'ml_id' => 'volvio', 'origen' => 'comprador', 'texto' => 'otra', 'enviado_en' => now()->addHours(3)]);

        $r = $this->informe();
        $this->assertSame(['enviada' => 2, 'no_hizo_falta' => 1, 'tope' => 1, 'fallida' => 1, 'volvieron' => 1], $r['automaticas']);

        Artisan::call('mensajeria:bot-informe', ['--sin-ia' => true]);
        $this->assertStringContainsString('Preguntas automáticas: enviadas 2 · no hizo falta 1 · por tope 1 · fallidas 1 · volvieron a escribir 1 de 2 (24 h)', Artisan::output());
    }

    public function test_sin_preguntas_automaticas_no_hay_linea(): void
    {
        $this->varias('sin_cambios', 1);

        $this->assertSame([], $this->informe()['automaticas']);
        Artisan::call('mensajeria:bot-informe', ['--sin-ia' => true]);
        $this->assertStringNotContainsString('Preguntas automáticas', Artisan::output());
    }

    public function test_corrido_completo_con_juez_guarda_el_resultado_de_las_preguntas(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->sugerencia('sin_cambios', ['caso' => 'pregunta', 'modo' => 'sugerencia']);
        }
        $this->juez(true);

        Artisan::call('mensajeria:bot-informe');

        $this->assertStringContainsString('Resultado guardado para la pantalla del bot.', Artisan::output());
        $c = \App\Models\Integraciones\MercadoLibreBotConfiguracion::actual();
        $this->assertNotNull($c->ultimo_informe_en);
        $this->assertEquals(['medidas' => 15, 'buenas' => 15, 'proporcion' => 1, 'cumple' => true], $c->ultimo_informe['pregunta']);
    }

    public function test_sin_juez_o_con_un_caso_no_guarda(): void
    {
        $this->varias('sin_cambios', 2);

        Artisan::call('mensajeria:bot-informe', ['--sin-ia' => true]);
        $this->juez(true);
        Artisan::call('mensajeria:bot-informe', ['--caso' => 'factura']);

        $this->assertNull(\App\Models\Integraciones\MercadoLibreBotConfiguracion::actual()->ultimo_informe_en);
    }

    // ---- Spec 135 ----

    public function test_la_postventa_automatica_va_en_su_linea_aparte_de_las_preguntas(): void
    {
        foreach (['enviada', 'enviada', 'no_hizo_falta', 'fallida'] as $estado) {
            $this->sugerencia('sin_cambios', ['caso' => 'danado', 'automatica' => $estado, 'automatica_en' => now()]);
        }
        $this->sugerencia('sin_cambios', ['caso' => 'factura', 'automatica' => 'enviada', 'automatica_en' => now()]);
        $this->sugerencia('sin_cambios', ['caso' => 'pregunta', 'modo' => 'sugerencia', 'automatica' => 'enviada', 'automatica_en' => now()]);

        $r = $this->informe();
        $this->assertSame(['enviada' => 3, 'no_hizo_falta' => 1, 'tope' => 0, 'fallida' => 1, 'volvieron' => 0, 'por_caso' => ['danado' => 2, 'factura' => 1]], $r['automaticas_postventa']);
        $this->assertSame(1, $r['automaticas']['enviada']);

        Artisan::call('mensajeria:bot-informe', ['--sin-ia' => true]);
        $this->assertStringContainsString('Post-venta automática: enviadas 3 (Producto dañado 2, Pide factura 1) · no hizo falta 1 · por tope 0 · fallidas 1', Artisan::output());
    }

    public function test_lo_que_mando_el_bot_solo_no_cuenta_como_buena(): void
    {
        $this->sugerencia('sin_cambios', ['caso' => 'danado', 'automatica' => 'enviada', 'automatica_en' => now()]);
        $this->sugerencia('sin_cambios', ['caso' => 'danado']);

        $this->assertSame(1, $this->informe()['casos']['danado']['total']);
    }

    public function test_corrido_completo_guarda_el_resultado_de_cada_caso_de_postventa(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->sugerencia('sin_cambios', ['caso' => 'danado']);
        }
        $this->sugerencia('sin_cambios', ['caso' => 'factura']);
        $this->sugerencia('sin_cambios', ['caso' => 'factura', 'adjuntos' => [1]]);
        $this->juez(true);

        Artisan::call('mensajeria:bot-informe');

        $postventa = \App\Models\Integraciones\MercadoLibreBotConfiguracion::actual()->ultimo_informe['postventa'];
        $this->assertEquals(['medidas' => 15, 'buenas' => 15, 'proporcion' => 1, 'cumple' => true], $postventa['danado']);
        $this->assertEquals(['medidas' => 2, 'buenas' => 2, 'proporcion' => 1, 'cumple' => false], $postventa['factura']);
        $this->assertArrayNotHasKey('equivocado', $postventa);
    }
}
