<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Tecnico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 107, US3 — ABM de Técnicos: alta/edición, baja lógica y bloqueo de eliminación. */
class TecnicoAbmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_alta_de_tecnico(): void
    {
        $resp = $this->postJson(route('tecnicos.store'), [
            'nombre' => 'Juan Pérez',
            'telefono' => '11-5555-1234',
            'especialidad' => 'Gasista matriculado',
        ]);

        $resp->assertCreated();
        $resp->assertJsonPath('ok', true);
        $this->assertDatabaseHas('tecnicos', ['nombre' => 'Juan Pérez', 'activo' => true]);
    }

    public function test_edicion_de_tecnico(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'activo' => true]);

        $resp = $this->patchJson(route('tecnicos.update', $tecnico), [
            'nombre' => 'Juan Pérez',
            'telefono' => '11-4444-0000',
        ]);

        $resp->assertOk();
        $this->assertSame('Juan Pérez', $tecnico->fresh()->nombre);
    }

    public function test_tecnico_inactivo_no_aparece_en_opciones(): void
    {
        $activo = Tecnico::create(['nombre' => 'Activo', 'activo' => true]);
        $inactivo = Tecnico::create(['nombre' => 'Inactivo', 'activo' => false]);

        $resp = $this->getJson(route('tecnicos.opciones'));
        $resp->assertOk();

        $ids = array_column($resp->json('data'), 'id');
        $this->assertContains($activo->id, $ids);
        $this->assertNotContains($inactivo->id, $ids);
    }

    public function test_tecnico_inactivo_sigue_visible_en_planificaciones_historicas(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'activo' => true]);
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
            'tecnico_id' => $tecnico->id,
        ]);

        $this->patchJson(route('tecnicos.estado', $tecnico), ['activo' => false])->assertOk();

        $resp = $this->getJson(route('planificaciones.show', $planificacion));
        $resp->assertOk();
        $resp->assertJsonPath('tecnico_id', $tecnico->id);
    }

    /**
     * Regresión (validación manual 05/12/2026): el catálogo del select sólo trae técnicos activos,
     * así que el formulario de edición necesita el técnico asignado aparte. Sin esto lo mostraba
     * vacío y al guardar sin tocar nada se perdía el técnico.
     */
    public function test_show_incluye_el_tecnico_inactivo_y_editar_lo_conserva(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'activo' => false]);
        $planificacion = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => '2027-08-05', 'estado' => 'pendiente',
            'tecnico_id' => $tecnico->id,
        ]);

        $this->getJson(route('planificaciones.show', $planificacion))
            ->assertOk()
            ->assertJsonPath('tecnico.id', $tecnico->id)
            ->assertJsonPath('tecnico.nombre', 'Juan')
            ->assertJsonPath('tecnico.activo', false);

        $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'instalacion', 'fecha' => '2027-08-05', 'estado' => 'pendiente',
            'tecnico_id' => $tecnico->id,
        ])->assertOk();

        $this->assertSame($tecnico->id, $planificacion->fresh()->tecnico_id);
    }

    /**
     * Regresión (validación manual 05/12/2026): el navegador manda el formulario form-encoded,
     * no JSON. Con `true`/`false` jQuery mandaba el texto "true"/"false" y la regla `boolean`
     * devolvía 422; el JS ahora manda 1/0. Este test fija ese contrato form-encoded.
     */
    public function test_alta_edicion_y_estado_aceptan_activo_form_encoded_1_0(): void
    {
        $json = ['Accept' => 'application/json'];

        $this->post(route('tecnicos.store'), ['nombre' => 'Form', 'activo' => '1'], $json)->assertCreated();
        $tecnico = Tecnico::where('nombre', 'Form')->firstOrFail();

        $this->patch(route('tecnicos.update', $tecnico), ['nombre' => 'Form', 'activo' => '0'], $json)->assertOk();
        $this->assertFalse((bool) $tecnico->fresh()->activo);

        $this->patch(route('tecnicos.estado', $tecnico), ['activo' => '1'], $json)->assertOk();
        $this->assertTrue((bool) $tecnico->fresh()->activo);
    }

    public function test_no_se_puede_eliminar_tecnico_con_planificaciones_asociadas(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'activo' => true]);
        Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => now()->toDateString(), 'estado' => 'pendiente',
            'tecnico_id' => $tecnico->id,
        ]);

        $resp = $this->deleteJson(route('tecnicos.destroy', $tecnico));

        $resp->assertStatus(409);
        $resp->assertJsonPath('ok', false);
        $this->assertDatabaseHas('tecnicos', ['id' => $tecnico->id]);
    }

    public function test_se_puede_eliminar_tecnico_sin_planificaciones(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Sin uso', 'activo' => true]);

        $resp = $this->deleteJson(route('tecnicos.destroy', $tecnico));

        $resp->assertOk();
        $this->assertDatabaseMissing('tecnicos', ['id' => $tecnico->id]);
    }
}
