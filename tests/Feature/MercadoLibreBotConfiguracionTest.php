<?php

namespace Tests\Feature;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 033, US1 (revisada por la spec 119): el encendido del bot ("Bot activo") y las instrucciones de
 * tono viven en la pantalla propia del bot; sólo Admin la puede guardar.
 */
class MercadoLibreBotConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private function autenticarAdmin(): void
    {
        $rol = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
        auth()->user()->roles()->attach($rol->id);
    }

    public function test_el_bot_arranca_apagado_y_la_pantalla_muestra_el_interruptor(): void
    {
        $this->autenticarAdmin();

        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->activo);

        $respuesta = $this->get(route('configuracion.mercadolibre.bot'));

        $respuesta->assertOk();
        $respuesta->assertSee('id="bot-activo"', false);
        $respuesta->assertSee('Bot activo');
        $respuesta->assertDontSee('Funciones Avanzadas');
    }

    public function test_guardar_el_interruptor_persiste_el_encendido(): void
    {
        $this->autenticarAdmin();

        $this->putJson(route('configuracion.mercadolibre.bot.guardar'), ['instrucciones_tono' => null, 'activo' => 1])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertTrue(MercadoLibreBotConfiguracion::actual()->activo);

        $this->putJson(route('configuracion.mercadolibre.bot.guardar'), ['instrucciones_tono' => null, 'activo' => 0])
            ->assertOk();
        $this->assertFalse(MercadoLibreBotConfiguracion::actual()->activo);
    }

    public function test_guardar_instrucciones_de_tono_persiste_el_cambio(): void
    {
        $this->autenticarAdmin();

        $respuesta = $this->putJson(route('configuracion.mercadolibre.bot.guardar'), [
            'instrucciones_tono' => 'Tono formal, tratar de usted al comprador.',
        ]);

        $respuesta->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('Tono formal, tratar de usted al comprador.', MercadoLibreBotConfiguracion::actual()->instrucciones_tono);
    }

    public function test_usuario_no_admin_no_puede_guardar_configuracion(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario);

        $respuesta = $this->putJson(route('configuracion.mercadolibre.bot.guardar'), [
            'instrucciones_tono' => 'Intento sin permiso.',
        ]);

        $respuesta->assertForbidden();
    }
}
