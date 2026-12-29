<?php

namespace Tests\Feature;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 126, US5 (antes 033 y 119): el encendido del bot vive en su pantalla propia, que muestra los
 * casos con sus textos de sólo lectura; sólo Admin lo puede cambiar, y hace falta la clave de la IA.
 */
class MercadoLibreBotConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private function autenticarAdmin(): void
    {
        $rol = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
        auth()->user()->roles()->attach($rol->id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['bot_mensajeria.ia.api_key' => 'clave-de-prueba']);
    }

    private function guardar(int $activo)
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.guardar'), ['activo' => $activo]);
    }

    public function test_el_bot_arranca_apagado_y_la_pantalla_muestra_el_interruptor_y_los_casos(): void
    {
        $this->autenticarAdmin();

        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->activo);

        $this->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('id="bot-activo"', false)
            ->assertSee('Bot activo')
            ->assertSee(config('bot_mensajeria.casos.factura.nombre'))
            ->assertSee(config('bot_mensajeria.casos.factura.textos.default'))
            ->assertDontSee('instrucciones_tono', false)
            ->assertDontSee('clave-de-prueba')
            ->assertDontSee('Funciones Avanzadas');
    }

    public function test_guardar_el_interruptor_persiste_el_encendido(): void
    {
        $this->autenticarAdmin();

        $this->guardar(1)->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue(MercadoLibreBotConfiguracion::actual()->activo);

        $this->guardar(0)->assertOk();
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->activo);
    }

    public function test_sin_clave_no_se_puede_encender_pero_si_apagar(): void
    {
        $this->autenticarAdmin();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);
        config(['bot_mensajeria.ia.api_key' => '']);

        $this->guardar(1)->assertStatus(422)->assertJsonFragment(['message' => 'No se puede encender el bot: falta cargar la clave de la IA en el servidor.']);
        $this->guardar(0)->assertOk();
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->activo);
    }

    public function test_usuario_no_admin_no_puede_guardar_configuracion(): void
    {
        $this->actingAs(User::factory()->create());

        $this->guardar(1)->assertForbidden();
    }

    // ---- Spec 133: interruptor de preguntas automáticas ----

    private function guardarAuto(mixed $activa)
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.preguntas-automaticas'), $activa === null ? [] : ['activa' => $activa]);
    }

    public function test_preguntas_automaticas_arrancan_apagadas_y_la_pantalla_muestra_el_interruptor_y_la_advertencia_sin_informe(): void
    {
        $this->autenticarAdmin();

        $configuracion = MercadoLibreBotConfiguracion::actual();
        $this->assertFalse($configuracion->preguntas_automaticas);
        $this->assertNull($configuracion->preguntas_automaticas_en);
        $this->assertFalse($configuracion->preguntasAutomaticas());

        $this->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('id="preguntas-automaticas"', false)
            ->assertSee('Responder solas las preguntas')
            ->assertSee('id="modal-preguntas-automaticas"', false)
            ->assertSee('Todavía no hay un informe guardado del bot');
    }

    public function test_prender_y_apagar_anota_quien_y_cuando(): void
    {
        $this->autenticarAdmin();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);

        $this->guardarAuto(true)->assertOk()->assertJson([
            'ok' => true, 'activa' => true,
            'mensaje' => 'Preguntas automáticas prendidas: el bot responde solo las que sabe.',
        ])->assertJsonMissingPath('aviso');

        $configuracion = MercadoLibreBotConfiguracion::actual();
        $this->assertTrue($configuracion->preguntasAutomaticas());
        $this->assertSame(auth()->id(), $configuracion->preguntas_automaticas_por);
        $this->assertNotNull($configuracion->preguntas_automaticas_en);

        $this->get(route('configuracion.index'))->assertSee('Cambiado por '.auth()->user()->name);

        $this->guardarAuto(false)->assertOk()->assertJson([
            'activa' => false, 'mensaje' => 'Preguntas automáticas apagadas: vuelven a quedar como sugerencia.',
        ]);
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->preguntas_automaticas);
    }

    public function test_con_el_bot_apagado_avisa_que_no_va_a_salir_nada(): void
    {
        $this->autenticarAdmin();

        $this->guardarAuto(true)->assertOk()->assertJson(['aviso' => 'El bot está apagado: no va a salir nada hasta encenderlo.']);
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->preguntasAutomaticas());
    }

    public function test_la_confirmacion_muestra_el_ultimo_informe_frente_al_criterio(): void
    {
        $this->autenticarAdmin();
        MercadoLibreBotConfiguracion::actual()->update([
            'ultimo_informe' => ['desde' => '18/11/2026', 'hasta' => '18/12/2026', 'pregunta' => ['medidas' => 20, 'buenas' => 18, 'proporcion' => 0.9, 'cumple' => false]],
            'ultimo_informe_en' => now(),
        ]);

        $this->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('del 18/11/2026 al 18/12/2026')
            ->assertSee('20 decisiones medidas')
            ->assertSee('90 % buenas')
            ->assertSee('No llega al criterio');
    }

    public function test_preguntas_automaticas_validacion_y_permiso(): void
    {
        $this->autenticarAdmin();
        $this->guardarAuto(null)->assertStatus(422)->assertJson(['ok' => false]);

        $this->actingAs(User::factory()->create());
        $this->guardarAuto(true)->assertForbidden();
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->preguntas_automaticas);
    }

    public function test_el_bot_tiene_su_pestana_en_configuracion_y_la_direccion_vieja_lleva_ahi(): void
    {
        $this->autenticarAdmin();

        $this->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('data-tab-clave="bot_mercadolibre"', false)
            ->assertSee('Bot de Mercado Libre');

        $this->get(route('configuracion.mercadolibre.bot'))
            ->assertRedirect(route('configuracion.index', ['tab' => 'bot_mercadolibre']));
    }

    // ---- Spec 135 ----

    private function guardarPostventa(?bool $activa)
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.postventa-automatica'), $activa === null ? [] : ['activa' => $activa]);
    }

    private function guardarCaso(string $caso, bool $activa)
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.postventa-automatica.caso', ['caso' => $caso]), ['activa' => $activa]);
    }

    public function test_postventa_automatica_arranca_apagada_y_la_pantalla_muestra_los_interruptores(): void
    {
        $this->autenticarAdmin();
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $this->assertFalse($configuracion->postventaAutomatica());
        $this->assertFalse($configuracion->casoAutomatico('factura'));

        $this->get(route('configuracion.index'))
            ->assertOk()
            ->assertSee('id="postventa-automatica"', false)
            ->assertSee('Responder sola la post-venta')
            ->assertSee('id="modal-postventa-automatica"', false)
            ->assertSee('id="postventa-caso-factura"', false)
            ->assertSee('id="postventa-caso-embalaje"', false)
            ->assertDontSee('id="postventa-caso-equivocado"', false)
            ->assertSee('Todavía no hay un informe guardado del bot por caso');
    }

    public function test_prender_el_general_y_un_caso_anota_quien_y_cuando(): void
    {
        $this->autenticarAdmin();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);

        $this->guardarPostventa(true)->assertOk()->assertJson(['ok' => true, 'activa' => true])->assertJsonMissingPath('aviso');
        $this->guardarCaso('factura', true)->assertOk()->assertJson(['ok' => true, 'caso' => 'factura', 'activa' => true])->assertJsonMissingPath('aviso');

        $configuracion = MercadoLibreBotConfiguracion::actual();
        $this->assertTrue($configuracion->postventaAutomatica());
        $this->assertSame(auth()->id(), $configuracion->postventa_automatica_por);
        $this->assertTrue($configuracion->casoAutomatico('factura'));
        $this->assertSame(auth()->id(), $configuracion->casoAutomaticoCambio('factura')['por']);
        $this->assertFalse($configuracion->casoAutomatico('danado'));

        $this->get(route('configuracion.index'))->assertSee('Prendido por '.auth()->user()->name);

        $this->guardarCaso('factura', false)->assertOk()->assertJson(['activa' => false]);
        $this->guardarPostventa(false)->assertOk()->assertJson(['activa' => false]);
        $configuracion->refresh();
        $this->assertFalse($configuracion->casoAutomatico('factura'));
        $this->assertFalse($configuracion->postventaAutomatica());
    }

    public function test_un_caso_avisa_si_el_general_o_el_bot_estan_apagados(): void
    {
        $this->autenticarAdmin();

        $this->guardarCaso('danado', true)->assertOk()->assertJson(['aviso' => 'El bot está apagado: no va a salir nada hasta encenderlo.']);
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);
        $this->guardarCaso('danado', true)->assertOk()->assertJson(['aviso' => 'La post-venta automática está apagada: no sale nada hasta prenderla.']);
        $this->guardarPostventa(true)->assertOk();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->guardarPostventa(true)->assertOk()->assertJson(['aviso' => 'El bot está apagado: no va a salir nada hasta encenderlo.']);
    }

    public function test_los_casos_de_persona_o_inexistentes_no_se_pueden_prender(): void
    {
        $this->autenticarAdmin();

        $this->guardarCaso('equivocado', true)->assertNotFound();
        $this->guardarCaso('inventado', true)->assertNotFound();
        $this->assertNull(MercadoLibreBotConfiguracion::actual()->postventa_casos);
    }

    public function test_postventa_automatica_validacion_y_permiso(): void
    {
        $this->autenticarAdmin();
        $this->guardarPostventa(null)->assertStatus(422)->assertJson(['ok' => false]);

        $this->actingAs(User::factory()->create());
        $this->guardarPostventa(true)->assertForbidden();
        $this->guardarCaso('factura', true)->assertForbidden();
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->postventa_automatica);
        $this->assertNull(MercadoLibreBotConfiguracion::actual()->postventa_casos);
    }

    public function test_al_lado_de_cada_caso_se_ve_el_ultimo_informe(): void
    {
        $this->autenticarAdmin();
        MercadoLibreBotConfiguracion::actual()->update([
            'ultimo_informe' => ['desde' => '29/11/2026', 'hasta' => '29/12/2026', 'pregunta' => ['medidas' => 0, 'buenas' => 0, 'proporcion' => null, 'cumple' => false],
                'postventa' => ['factura' => ['medidas' => 6, 'buenas' => 5, 'proporcion' => 5 / 6, 'cumple' => false]]],
            'ultimo_informe_en' => now(),
        ]);

        $this->get(route('configuracion.index'))->assertOk()
            ->assertSee('Informe: 5 de 6 buenas · no llega al criterio')
            ->assertSee('del 29/11/2026 al 29/12/2026');
    }
    /** Spec 136: el primer contacto de los reclamos arranca apagado; prenderlo anota quién y cuándo. */
    public function test_primer_contacto_de_reclamos_y_sus_textos(): void
    {
        $this->autenticarAdmin();

        $this->get(route('configuracion.index'))->assertOk()
            ->assertSee('id="reclamos-primer-contacto"', false)
            ->assertSee(config('bot_mensajeria.reclamos.textos.arrepentimiento.cualquiera'));
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->primerContactoReclamos());

        $this->putJson(route('configuracion.mercadolibre.bot.reclamos-primer-contacto'), ['activa' => 1])
            ->assertOk()->assertJsonPath('activa', true)->assertJsonPath('aviso', 'El bot está apagado: no va a salir nada hasta encenderlo.');
        $c = MercadoLibreBotConfiguracion::actual();
        $this->assertTrue((bool) $c->reclamos_primer_contacto);
        $this->assertSame(auth()->id(), $c->reclamos_primer_contacto_por);

        $textos = $c->textosReclamos();
        $textos['arrepentimiento']['cualquiera'] = 'Hola, ya recibimos tu pedido de devolución y lo estamos gestionando.';
        $this->putJson(route('configuracion.mercadolibre.bot.reclamos-textos'), ['textos' => $textos])->assertOk();
        $this->assertSame($textos['arrepentimiento']['cualquiera'], MercadoLibreBotConfiguracion::actual()->textoReclamo('arrepentimiento', 'desconocida'));

        $textos['arrepentimiento']['cualquiera'] = 'Escribinos a ventas@pompei.com.ar por cualquier cosa, gracias';
        $this->putJson(route('configuracion.mercadolibre.bot.reclamos-textos'), ['textos' => $textos])->assertStatus(422);
        $textos['arrepentimiento']['cualquiera'] = '';
        $this->putJson(route('configuracion.mercadolibre.bot.reclamos-textos'), ['textos' => $textos])->assertStatus(422);
    }

    public function test_primer_contacto_de_reclamos_solo_admin(): void
    {
        $this->putJson(route('configuracion.mercadolibre.bot.reclamos-primer-contacto'), ['activa' => 1])->assertForbidden();
        $this->assertFalse((bool) MercadoLibreBotConfiguracion::actual()->reclamos_primer_contacto);
    }
}
