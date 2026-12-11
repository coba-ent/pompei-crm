<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Responsable;
use App\Models\Rol;
use App\Models\Tecnico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 11/12/2026 (pedidos de Pompei): Responsable pasa a ser una lista propia de personas (Tommy, Tania,
 * Juan I) y un mismo técnico no puede tener dos planificaciones que se crucen.
 */
class ResponsablesYCruceTecnicoTest extends TestCase
{
    use RefreshDatabase;

    private Tecnico $mauricio;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        $this->mauricio = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
    }

    private function alta(array $extra)
    {
        return $this->postJson(route('planificaciones.store'), array_merge(
            ['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'tecnico_id' => $this->mauricio->id], $extra));
    }

    public function test_la_migracion_carga_los_tres_responsables_y_las_opciones_los_devuelven(): void
    {
        $nombres = collect($this->getJson(route('responsables.opciones'))->assertOk()->json('data'))->pluck('nombre')->all();

        $this->assertSame(['Juan I', 'Tania', 'Tommy'], $nombres);
    }

    public function test_se_guarda_el_responsable_y_se_rechaza_un_usuario(): void
    {
        $tania = Responsable::where('nombre', 'Tania')->first();

        $this->alta(['responsable_id' => $tania->id, 'tecnico_id' => null])->assertCreated();
        $this->assertSame($tania->id, Planificacion::first()->responsable_id);
        $this->assertSame('Tania', Planificacion::first()->responsable->nombre);

        $this->alta(['fecha' => '2026-12-15', 'responsable_id' => 999, 'tecnico_id' => null])
            ->assertStatus(422)->assertJsonValidationErrors(['responsable_id']);
    }

    public function test_crear_renombrar_y_no_eliminar_un_responsable_en_uso(): void
    {
        $id = $this->postJson(route('responsables.store'), ['nombre' => 'Pedro'])->assertCreated()->json('responsable.id');
        $this->patchJson(route('responsables.update', $id), ['nombre' => 'Pedro G'])->assertOk();
        $this->assertSame('Pedro G', Responsable::find($id)->nombre);

        $this->alta(['responsable_id' => $id, 'tecnico_id' => null])->assertCreated();
        $this->deleteJson(route('responsables.destroy', $id))->assertStatus(409);

        $otro = $this->postJson(route('responsables.store'), ['nombre' => 'Temporal'])->json('responsable.id');
        $this->deleteJson(route('responsables.destroy', $otro))->assertOk();
        $this->assertNull(Responsable::find($otro));
    }

    public function test_mismo_tecnico_en_horarios_superpuestos_se_rechaza(): void
    {
        $this->alta(['hora' => '09:00', 'hora_hasta' => '11:00'])->assertCreated();

        $resp = $this->alta(['hora' => '10:00', 'hora_hasta' => '12:00']);

        $resp->assertStatus(422)->assertJsonValidationErrors(['tecnico_id']);
        $this->assertStringContainsString('Mauricio ya tiene otra planificación que se cruza: 14/12/2026, 9 a 11', $resp->json('errors.tecnico_id.0'));
    }

    public function test_horarios_que_no_se_pisan_o_sin_tecnico_se_permiten(): void
    {
        $this->alta(['hora' => '09:00', 'hora_hasta' => '11:00'])->assertCreated();

        $this->alta(['hora' => '11:00', 'hora_hasta' => '13:00'])->assertCreated(); // termina justo cuando empieza
        $this->alta(['hora' => '09:00', 'hora_hasta' => '11:00', 'tecnico_id' => null])->assertCreated();
        $this->alta(['fecha' => '2026-12-15', 'hora' => '09:00', 'hora_hasta' => '11:00'])->assertCreated();
    }

    public function test_todo_el_dia_choca_con_cualquier_otra_de_ese_dia(): void
    {
        $this->alta(['hora' => '12:00', 'hora_hasta' => '13:00'])->assertCreated();

        $this->alta(['todo_el_dia' => 1])->assertStatus(422)->assertJsonValidationErrors(['tecnico_id']);

        // Y al revés: un rango de varios días de todo el día bloquea un horario en el medio.
        $this->alta(['fecha' => '2026-12-16', 'fecha_hasta' => '2026-12-18', 'todo_el_dia' => 1])->assertCreated();
        $this->alta(['fecha' => '2026-12-17', 'hora' => '09:00', 'hora_hasta' => '10:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['tecnico_id']);
    }

    public function test_editar_sin_mover_un_cruce_existente_no_traba_y_las_canceladas_no_cuentan(): void
    {
        $a = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'tecnico_id' => $this->mauricio->id, 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'tecnico_id' => $this->mauricio->id, 'estado' => 'pendiente']);

        $this->putJson(route('planificaciones.update', $a), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'todo_el_dia' => 1, 'estado' => 'pendiente',
            'tecnico_id' => $this->mauricio->id, 'notas' => 'cambio sólo la nota',
        ])->assertOk();

        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-15', 'tecnico_id' => $this->mauricio->id, 'estado' => 'cancelada']);
        $this->alta(['fecha' => '2026-12-15', 'todo_el_dia' => 1])->assertCreated();
    }
}
