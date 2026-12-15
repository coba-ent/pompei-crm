<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 124: quién ve la bandeja (US1 esc. 6) y la IA oculta con el bot apagado (FR-006). */
class AccesoBandejaTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    public function test_con_permiso_ve_el_item_del_menu_y_la_bandeja(): void
    {
        $this->get('/mensajeria')
            ->assertOk()
            ->assertSee('Mensajes de Mercado Libre')
            ->assertSee('btn-mensajeria-contexto', false);
    }

    public function test_sin_permiso_no_entra_ni_al_panel(): void
    {
        $conversacion = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA111', 'estado' => 'pendiente',
        ]);

        $this->actingAs(User::factory()->create());

        $this->get('/mensajeria')->assertForbidden();
        $this->getJson("/mensajeria/{$conversacion->id}/contexto")->assertForbidden();
        $this->getJson("/mensajeria/{$conversacion->id}/envio")->assertForbidden();
    }

    public function test_sugerencias_de_ia_ocultas_con_el_bot_apagado(): void
    {
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->get('/mensajeria')->assertOk()->assertDontSee('btn-pedir-sugerencia', false);

        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);
        $this->get('/mensajeria')->assertOk()->assertSee('btn-pedir-sugerencia', false);
    }
}
