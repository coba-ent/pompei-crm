<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Trabajo;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 120, US1 — trabajos a realizar en la planificación: sólo Instalación y Otro (FR-002/FR-003),
 * Envío los limpia al guardar (FR-004) y se exponen ordenados en show/detalle/data (FR-008).
 */
class PlanificacionTrabajosTest extends TestCase
{
    use RefreshDatabase;

    private Trabajo $vanitory;

    private Trabajo $filtro;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        $this->vanitory = Trabajo::where('nombre', 'Colocación de vanitory')->firstOrFail();
        $this->filtro = Trabajo::where('nombre', 'Cambio de filtro')->firstOrFail();
    }

    public function test_instalacion_y_otro_guardan_varios_trabajos(): void
    {
        foreach (['instalacion', 'otro'] as $tipo) {
            $this->postJson(route('planificaciones.store'), [
                'tipo' => $tipo, 'fecha' => '2026-12-14',
                'trabajo_ids' => [$this->vanitory->id, $this->filtro->id],
            ])->assertCreated();

            $this->assertEqualsCanonicalizing(
                [$this->vanitory->id, $this->filtro->id],
                Planificacion::latest('id')->first()->trabajos->pluck('id')->all(),
            );
        }
    }

    public function test_envio_ignora_los_trabajos(): void
    {
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'envio', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->vanitory->id],
        ])->assertCreated();

        $this->assertSame(0, Planificacion::first()->trabajos()->count());
    }

    public function test_pasar_de_instalacion_a_envio_borra_los_trabajos(): void
    {
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->vanitory->id],
        ])->assertCreated();
        $p = Planificacion::first();

        $this->putJson(route('planificaciones.update', $p), [
            'tipo' => 'envio', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->vanitory->id],
        ])->assertOk();

        $this->assertSame(0, $p->trabajos()->count());
    }

    public function test_editar_reemplaza_los_trabajos(): void
    {
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->vanitory->id],
        ])->assertCreated();
        $p = Planificacion::first();

        $this->putJson(route('planificaciones.update', $p), [
            'tipo' => 'otro', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->filtro->id],
        ])->assertOk();

        $this->assertSame([$this->filtro->id], $p->trabajos()->pluck('trabajos.id')->all());
    }

    public function test_trabajo_inexistente_falla(): void
    {
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'trabajo_ids' => [999999],
        ])->assertStatus(422)->assertJsonValidationErrors(['trabajo_ids.0']);
    }

    public function test_show_detalle_y_data_devuelven_los_trabajos_ordenados(): void
    {
        $venta = Venta::factory()->create();
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'venta_ids' => [$venta->id],
            'trabajo_ids' => [$this->vanitory->id, $this->filtro->id],
        ])->assertCreated();
        $p = Planificacion::first();

        $this->getJson(route('planificaciones.show', $p))->assertOk()
            ->assertJsonPath('trabajos.0.nombre', 'Cambio de filtro')
            ->assertJsonPath('trabajos.1.nombre', 'Colocación de vanitory');

        $this->getJson(route('planificaciones.detalle', $p))->assertOk()
            ->assertJsonPath('trabajos.0.nombre', 'Cambio de filtro');

        $data = $this->getJson(route('planificaciones.data', ['venta_id' => $venta->id, 'draw' => 1, 'start' => 0, 'length' => 10]))->assertOk();
        $this->assertSame(['Cambio de filtro', 'Colocación de vanitory'], $data->json('data.0.trabajos'));
    }

    public function test_eliminar_la_planificacion_borra_sus_filas_pero_no_el_trabajo(): void
    {
        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'trabajo_ids' => [$this->vanitory->id],
        ])->assertCreated();

        $this->deleteJson(route('planificaciones.destroy', Planificacion::first()))->assertOk();

        $this->assertDatabaseCount('planificacion_trabajo', 0);
        $this->assertNotNull(Trabajo::find($this->vanitory->id));
    }
}
