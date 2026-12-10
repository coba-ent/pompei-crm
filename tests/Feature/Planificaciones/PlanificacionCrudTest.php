<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 107, US1/US2 — alta, validación, coherencia tipo↔asignado, transiciones de estado libres
 * y borrado físico de Planificaciones.
 */
class PlanificacionCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_alta_con_campos_obligatorios_queda_pendiente(): void
    {
        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion',
            'fecha' => now()->toDateString(),
        ]);

        $resp->assertCreated();
        $resp->assertJsonPath('ok', true);

        $this->assertSame(1, Planificacion::count());
        $this->assertSame('pendiente', Planificacion::first()->estado);
    }

    public function test_fecha_y_tipo_son_obligatorios(): void
    {
        $resp = $this->postJson(route('planificaciones.store'), []);

        $resp->assertStatus(422);
        $resp->assertJsonValidationErrors(['tipo', 'fecha']);
    }

    public function test_estado_inicial_siempre_es_pendiente_aunque_se_mande_otro(): void
    {
        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'otro',
            'fecha' => now()->toDateString(),
            'estado' => 'realizada',
        ]);

        $resp->assertCreated();
        $this->assertSame('pendiente', Planificacion::first()->estado);
    }

    public function test_tipo_envio_con_tecnico_falla_validacion(): void
    {
        $tecnico = \App\Models\Tecnico::create(['nombre' => 'Juan', 'activo' => true]);

        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'envio',
            'fecha' => now()->toDateString(),
            'tecnico_id' => $tecnico->id,
        ]);

        $resp->assertStatus(422);
        $resp->assertJsonValidationErrors(['tecnico_id']);
    }

    public function test_tipo_instalacion_con_transportista_falla_validacion(): void
    {
        $transportista = \App\Models\Transportista::create(['nombre' => 'Transportes SA']);

        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion',
            'fecha' => now()->toDateString(),
            'transportista_id' => $transportista->id,
        ]);

        $resp->assertStatus(422);
        $resp->assertJsonValidationErrors(['transportista_id']);
    }

    public function test_tipo_otro_admite_tecnico_y_transportista(): void
    {
        $tecnico = \App\Models\Tecnico::create(['nombre' => 'Juan', 'activo' => true]);
        $transportista = \App\Models\Transportista::create(['nombre' => 'Transportes SA']);

        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'otro',
            'fecha' => now()->toDateString(),
            'tecnico_id' => $tecnico->id,
            'transportista_id' => $transportista->id,
        ]);

        $resp->assertCreated();
    }

    public function test_edicion_actualiza_los_campos(): void
    {
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
        ]);

        $resp = $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'instalacion',
            'fecha' => now()->addDay()->toDateString(),
            'direccion' => 'Nueva dirección 123',
        ]);

        $resp->assertOk();
        $planificacion->refresh();
        $this->assertSame('Nueva dirección 123', $planificacion->direccion);
    }

    public function test_cambio_de_estado_permite_todas_las_transiciones_incluida_la_vuelta(): void
    {
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
        ]);

        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'realizada'])->assertOk();
        $this->assertSame('realizada', $planificacion->fresh()->estado);

        // FR-005: los estados no son de una sola vía — la vuelta explícita debe permitirse.
        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'pendiente'])->assertOk();
        $this->assertSame('pendiente', $planificacion->fresh()->estado);

    }

    /** 10/12/2026: cancelar = eliminar. La planificación se borra (con sus vínculos), no queda "cancelada". */
    public function test_cancelar_elimina_la_planificacion_y_no_toca_la_venta(): void
    {
        $venta = Venta::factory()->create();
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
        ]);
        $planificacion->ventas()->sync([$venta->id]);
        $planificacion->trabajos()->sync([\App\Models\Trabajo::firstOrFail()->id]);

        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'cancelada'])
            ->assertOk()->assertJsonPath('eliminada', true);

        $this->assertNull(Planificacion::find($planificacion->id));
        $this->assertDatabaseCount('planificacion_venta', 0);
        $this->assertDatabaseCount('planificacion_trabajo', 0);
        $this->assertNotNull(Venta::find($venta->id));
    }

    public function test_no_se_puede_guardar_una_planificacion_como_cancelada(): void
    {
        $this->postJson(route('planificaciones.store'), ['tipo' => 'otro', 'fecha' => now()->toDateString(), 'estado' => 'cancelada'])
            ->assertStatus(422)->assertJsonValidationErrors(['estado']);

        $planificacion = Planificacion::create(['tipo' => 'otro', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $this->putJson(route('planificaciones.update', $planificacion), ['tipo' => 'otro', 'fecha' => now()->toDateString(), 'estado' => 'cancelada'])
            ->assertStatus(422)->assertJsonValidationErrors(['estado']);
    }

    public function test_borrado_es_fisico_no_soft_delete(): void
    {
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
        ]);

        $resp = $this->deleteJson(route('planificaciones.destroy', $planificacion));

        $resp->assertOk();
        $this->assertSame(0, Planificacion::count());
        $this->assertDatabaseMissing('planificaciones', ['id' => $planificacion->id]);
    }

    public function test_eliminar_planificacion_no_afecta_la_venta_asociada(): void
    {
        $venta = Venta::factory()->create();
        $planificacion = Planificacion::create([
            'tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
        ]);
        $planificacion->ventas()->sync([$venta->id]);

        $this->deleteJson(route('planificaciones.destroy', $planificacion))->assertOk();

        $this->assertDatabaseHas('ventas', ['id' => $venta->id]);
        $this->assertDatabaseMissing('planificacion_venta', ['venta_id' => $venta->id]);
    }
}
