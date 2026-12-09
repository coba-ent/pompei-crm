<?php

namespace Tests\Feature\Configuracion;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Spec 043 revisada por la spec 119: Configuración & Ajustes ya no tiene "Funciones Avanzadas"; todas
 * las pestañas están siempre visibles y Depósitos es la de por defecto.
 */
class TabsConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $admin = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
        $user = User::factory()->create();
        $user->roles()->attach($admin->id);
        $this->actingAs($user);

        return $user;
    }

    public function test_depositos_es_la_pestana_por_defecto_y_no_hay_funciones_avanzadas(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(route('configuracion.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['nav-link active', 'id="tab-depositos-btn"'], false);
        $response->assertDontSee('tab-funciones', false);
        $response->assertDontSee('Funciones Avanzadas');
    }

    public function test_todas_las_pestanas_estan_visibles(): void
    {
        $this->actingAsAdmin();

        $html = $this->get(route('configuracion.index'))->assertOk()->getContent();

        foreach (['depositos', 'mercadolibre', 'tiendanube', 'facturacion_electronica', 'whatsapp', 'ventas', 'vendedores'] as $clave) {
            $this->assertMatchesRegularExpression(
                '/<li class="nav-item" role="presentation" data-tab-clave="'.$clave.'">/',
                $html,
                "La pestaña {$clave} tiene que estar visible."
            );
        }
        $this->assertStringNotContainsString('d-none" role="presentation" data-tab-clave', $html);
    }

    public function test_la_pantalla_de_funciones_avanzadas_ya_no_existe(): void
    {
        $this->actingAsAdmin();

        $this->get('/configuracion/funciones')->assertNotFound();
        $this->assertFalse(Schema::hasTable('funciones_avanzadas'));
        $this->assertNull(Permiso::where('codigo', 'configuracion.funciones')->first());
    }
}
