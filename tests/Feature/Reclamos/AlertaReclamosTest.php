<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\User;
use App\Support\Monitoreo\Alertas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Spec 134, US1 — reclamos en la barra superior: tarea pendiente, "nuevo" por usuario. */
class AlertaReclamosTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
    }

    private function reclamo(int $id, array $a = []): MercadoLibreReclamo
    {
        return MercadoLibreReclamo::create($a + ['ml_claim_id' => $id, 'tipo' => 'mediations', 'estado' => 'opened', 'etapa' => 'claim',
            'responsable_accion' => 'respondent', 'espera_a_pompei' => true, 'novedad_en' => now(), 'abierto_en' => now()]);
    }

    public function test_cantidad_orden_y_visto_que_no_baja_el_numero(): void
    {
        $tranquilo = $this->reclamo(1);
        $urgente = $this->reclamo(2, ['accion_obligatoria' => 'send_message_to_complainant', 'accion_obligatoria_vence_en' => now()->addHours(3)]);
        $this->reclamo(3, ['espera_a_pompei' => false, 'responsable_accion' => 'complainant']);

        $r = $this->getJson('/mensajeria/reclamos/alerta')->assertOk()->assertJsonPath('cantidad', 2)->assertJsonPath('nuevos', 2);
        $this->assertSame([$urgente->id, $tranquilo->id], array_column($r->json('items'), 'id'));
        $this->assertTrue($r->json('items.0.obligatoria'));

        $this->postJson('/mensajeria/reclamos/alerta/vistos', ['claves' => array_column($r->json('items'), 'clave')])
            ->assertOk()->assertJsonPath('cantidad', 2)->assertJsonPath('nuevos', 0);

        // Otra persona lo sigue viendo nuevo.
        $otro = User::factory()->create();
        $otro->roles()->attach(auth()->user()->roles()->first()->id);
        $this->actingAs($otro)->getJson('/mensajeria/reclamos/alerta')->assertJsonPath('nuevos', 2);
    }

    public function test_novedad_posterior_vuelve_a_resaltar_y_abrir_la_ficha_la_marca_vista(): void
    {
        $this->simularMl();
        $r = $this->reclamo(1, ['sincronizado_en' => now()]);
        $this->postJson('/mensajeria/reclamos/alerta/vistos', ['claves' => ['reclamo:'.$r->id.':'.$r->novedad_en->getTimestamp()]]);
        $this->getJson('/mensajeria/reclamos/alerta')->assertJsonPath('nuevos', 0);

        $this->travel(1)->minutes();
        $r->update(['novedad_en' => now()]);
        $this->getJson('/mensajeria/reclamos/alerta')->assertJsonPath('nuevos', 1);

        $this->getJson("/mensajeria/reclamos/{$r->id}")->assertOk();
        $this->getJson('/mensajeria/reclamos/alerta')->assertJsonPath('nuevos', 0)->assertJsonPath('cantidad', 1);
    }

    public function test_monitoreo_no_borra_las_marcas_de_reclamos(): void
    {
        DB::table('notificaciones_leidas')->insert(['user_id' => auth()->id(), 'clave' => 'reclamo:1:123', 'leida_en' => now()]);
        app(Alertas::class)->limpiarMarcasHuerfanas(auth()->id(), []);

        $this->assertDatabaseHas('notificaciones_leidas', ['clave' => 'reclamo:1:123']);
    }

    public function test_sin_permiso_no_ve_la_alerta(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/mensajeria/reclamos/alerta')->assertForbidden();
    }
}
