<?php

namespace Tests\Feature;

use App\Models\Integraciones\MercadoLibreBotConfiguracion as Config;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Spec 126, US5 (antes 033 y 119) y spec 132, US1: el bot tiene un solo modo —Apagado, Sugerencias o
 * Automático— en su pantalla propia, con la lista de lo que sale solo; sólo Admin lo cambia, y hace
 * falta la clave de la IA para encenderlo.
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
        Cache::flush();
        Http::fake(['api.argentinadatos.com/*' => Http::response([])]);
        config(['bot_mensajeria.ia.api_key' => 'clave-de-prueba']);
    }

    private function guardar(string $modo)
    {
        return $this->putJson(route('configuracion.mercadolibre.bot.guardar'), ['modo' => $modo]);
    }

    public function test_el_bot_arranca_apagado_y_la_pantalla_muestra_el_modo_la_lista_y_los_casos(): void
    {
        $this->autenticarAdmin();

        $this->assertSame(Config::APAGADO, Config::actual()->modo());

        $this->get(route('configuracion.mercadolibre.bot'))
            ->assertOk()
            ->assertSee('id="bot-modo-apagado"', false)
            ->assertSee('id="bot-modo-automatico"', false)
            ->assertSee('Con el modo automático, el bot contesta solo:')
            // La lista sale del catálogo: los automáticos salen solos, los de sugerencia y persona no.
            ->assertSee('Post-venta: '.config('bot_mensajeria.casos.factura.nombre'))
            ->assertSee('Preguntas de publicaciones')
            ->assertSee('Fuera de horario')
            ->assertSee(config('bot_mensajeria.casos.cuando_llega.nombre'))
            ->assertSee(config('bot_mensajeria.casos.reclamo.nombre'))
            ->assertDontSee('Post-venta: '.config('bot_mensajeria.casos.cuando_llega.nombre'))
            ->assertSee('Todavía no hay un informe guardado del bot')
            ->assertSee(config('bot_mensajeria.casos.factura.textos.default'))
            ->assertDontSee('clave-de-prueba')
            ->assertDontSee('id="bot-activo"', false);
    }

    public function test_cada_modo_se_guarda_y_queda_registrado_quien_lo_cambio(): void
    {
        $this->autenticarAdmin();

        $this->guardar('sugerencias')->assertOk()->assertJson(['ok' => true, 'modo' => 'sugerencias']);
        $this->assertSame(Config::SUGERENCIAS, Config::actual()->modo());
        $this->assertFalse(Config::actual()->automatico());

        $this->guardar('automatico')->assertOk()
            ->assertJsonPath('modo', 'automatico')
            ->assertJsonPath('mensaje', 'Modo automático activado: el bot contesta solo lo de la lista.')
            ->assertJsonPath('cambiado', fn ($t) => str_starts_with($t, 'Modo cambiado por '.auth()->user()->name.' el '));
        $this->assertTrue(Config::actual()->automatico());
        $this->assertSame(auth()->id(), Config::actual()->actualizada_por);

        // Apagar no deja un automático "dormido".
        $this->guardar('apagado')->assertOk();
        $this->assertSame([false, false], [Config::actual()->activo, Config::actual()->automatico]);
        $this->guardar('sugerencias');
        $this->assertSame(Config::SUGERENCIAS, Config::actual()->modo());
    }

    public function test_una_configuracion_encendida_de_antes_queda_en_sugerencias(): void
    {
        Config::actual()->update(['activo' => true]); // como queda en producción después de migrar (FR-017)

        $this->assertSame(Config::SUGERENCIAS, Config::actual()->modo());
        $this->assertFalse(Config::actual()->automatico());
    }

    public function test_modo_invalido_y_sin_clave_no_se_puede_encender_pero_si_apagar(): void
    {
        $this->autenticarAdmin();
        $this->guardar('turbo')->assertStatus(422);
        $this->putJson(route('configuracion.mercadolibre.bot.guardar'), ['activo' => 1])->assertStatus(422);

        Config::actual()->update(['activo' => true]);
        config(['bot_mensajeria.ia.api_key' => '']);

        foreach (['sugerencias', 'automatico'] as $modo) {
            $this->guardar($modo)->assertStatus(422)->assertJsonFragment(['message' => 'No se puede encender el bot: falta cargar la clave de la IA en el servidor.']);
        }
        $this->guardar('apagado')->assertOk();
        $this->assertSame(Config::APAGADO, Config::actual()->modo());
    }

    public function test_la_confirmacion_muestra_el_ultimo_informe_frente_al_criterio(): void
    {
        $this->autenticarAdmin();
        Config::actual()->update(['ultimo_informe_en' => now(), 'ultimo_informe' => ['desde' => '18/11/2026', 'hasta' => '18/12/2026', 'casos' => [
            'factura' => ['nombre' => 'Pide factura', 'medidas' => 20, 'buenas' => 20, 'proporcion' => 1.0, 'cumple' => true],
            'pregunta' => ['nombre' => 'Preguntas de publicaciones', 'medidas' => 3, 'buenas' => 3, 'proporcion' => 1.0, 'cumple' => false],
        ]]]);

        $this->get(route('configuracion.mercadolibre.bot'))->assertOk()
            ->assertSee('del 18/11/2026 al 18/12/2026')
            ->assertSee('No cumple')
            ->assertSee('Hay casos que no llegan al criterio (15 decisiones medidas y 95 % buenas). Se puede activar igual.');
    }

    public function test_usuario_no_admin_no_puede_cambiar_el_modo(): void
    {
        $this->actingAs(User::factory()->create());

        $this->guardar('automatico')->assertForbidden();
        $this->assertSame(Config::APAGADO, Config::actual()->modo());
    }
}
