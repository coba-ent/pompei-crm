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

        $this->get(route('configuracion.mercadolibre.bot'))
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
}
