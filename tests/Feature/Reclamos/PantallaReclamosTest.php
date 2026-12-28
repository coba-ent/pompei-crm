<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 134, US3 — pantalla Reclamos y menú. */
class PantallaReclamosTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    private function reclamo(int $id, array $a = []): MercadoLibreReclamo
    {
        return MercadoLibreReclamo::create($a + ['ml_claim_id' => $id, 'tipo' => 'mediations', 'estado' => 'opened', 'etapa' => 'claim', 'abierto_en' => now()]);
    }

    private function ids(array $query = []): array
    {
        $r = $this->getJson('/mensajeria/reclamos/datatable?'.http_build_query($query + ['draw' => 1, 'start' => 0, 'length' => 50]))->assertOk();

        return collect($r->json('data'))->pluck('reclamo')->map(fn ($v) => (int) $v)->sort()->values()->all();
    }

    public function test_vistas_y_filtro_por_tipo(): void
    {
        $this->reclamo(1, ['espera_a_pompei' => true, 'responsable_accion' => 'respondent']);
        $this->reclamo(2);
        $this->reclamo(3, ['estado' => 'closed']);
        $this->reclamo(4, ['tipo' => 'cancel_purchase']);
        $this->reclamo(5, ['tipo' => 'returns']);

        $this->assertSame([1, 2, 3, 5], $this->ids());
        $this->assertSame([1], $this->ids(['vista' => 'me_toca']));
        $this->assertSame([1, 2, 5], $this->ids(['vista' => 'abiertos']));
        $this->assertSame([3], $this->ids(['vista' => 'cerrados']));
        $this->assertSame([4], $this->ids(['tipo' => ['cancel_purchase']]));
        $this->assertSame([5], $this->ids(['tipo' => ['returns'], 'search' => ['value' => '5']]));
    }

    public function test_pantalla_y_menu(): void
    {
        $this->get('/mensajeria/reclamos')->assertOk()->assertSee('Reclamos de Mercado Libre')->assertSee('tabla-reclamos', false);
        $this->get('/mensajeria/reclamos')->assertSee(route('mensajeria.reclamos.index'), false);
    }

    public function test_sin_permiso(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/mensajeria/reclamos')->assertForbidden();
        $this->getJson('/mensajeria/reclamos/datatable')->assertForbidden();
    }
}
