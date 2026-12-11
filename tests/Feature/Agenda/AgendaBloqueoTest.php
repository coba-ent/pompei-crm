<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaBloqueo;
use App\Models\Planificacion;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActuaComoUsuarioConPermisos;
use Tests\TestCase;

/** Spec 123, US2 — ABM de bloqueos, eventos de fondo y aviso de planificaciones afectadas. */
class AgendaBloqueoTest extends TestCase
{
    use ActuaComoUsuarioConPermisos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_crear_dia_entero_y_avisar_afectadas(): void
    {
        $pendiente = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-25', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-25', 'estado' => 'realizada']); // no cuenta

        $resp = $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'todo_el_dia' => 1, 'motivo' => 'Navidad'])
            ->assertCreated();

        $this->assertSame('2026-12-25', $resp->json('bloqueo.fecha_hasta'));
        $this->assertSame([$pendiente->id], array_column($resp->json('afectadas'), 'id'));
        $this->assertNotNull(Planificacion::find($pendiente->id), 'Las planificaciones no se tocan.');
    }

    public function test_bloqueo_de_franja_solo_afecta_las_que_se_pisan(): void
    {
        $manana = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-24', 'hora' => '08:00', 'hora_hasta' => '09:30', 'estado' => 'pendiente']);
        $pisa = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-24', 'hora' => '10:30', 'estado' => 'pendiente']);
        $todoElDia = Planificacion::create(['tipo' => 'otro', 'fecha' => '2026-12-24', 'estado' => 'pendiente']);

        $resp = $this->postJson(route('calendario.bloqueos.store'), [
            'fecha_desde' => '2026-12-24', 'todo_el_dia' => 0, 'hora_desde' => '10:00', 'hora_hasta' => '13:30', 'motivo' => 'Víspera',
        ])->assertCreated();

        $this->assertEqualsCanonicalizing([$pisa->id, $todoElDia->id], array_column($resp->json('afectadas'), 'id'));
        $this->assertNotContains($manana->id, array_column($resp->json('afectadas'), 'id'));
    }

    public function test_validaciones(): void
    {
        $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'todo_el_dia' => 1])
            ->assertStatus(422)->assertJsonValidationErrors(['motivo']);
        $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-20', 'todo_el_dia' => 1, 'motivo' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors(['fecha_hasta']);
        $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'todo_el_dia' => 0, 'motivo' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors(['hora_desde', 'hora_hasta']);
        $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'todo_el_dia' => 0, 'hora_desde' => '12:00', 'hora_hasta' => '10:00', 'motivo' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors(['hora_hasta']);
    }

    public function test_eventos_de_fondo_por_solapamiento(): void
    {
        AgendaBloqueo::create(['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-25', 'motivo' => 'Navidad']);
        AgendaBloqueo::create(['fecha_desde' => '2026-12-23', 'fecha_hasta' => '2026-12-24', 'hora_desde' => '10:00', 'hora_hasta' => '13:30', 'motivo' => 'Corte']);
        AgendaBloqueo::create(['fecha_desde' => '2027-01-10', 'fecha_hasta' => '2027-01-10', 'motivo' => 'Fuera']);

        $eventos = $this->getJson(route('calendario.bloqueos.eventos', ['start' => '2026-12-21', 'end' => '2026-12-28']))->assertOk()->json();

        $navidad = collect($eventos)->firstWhere('title', 'Navidad');
        $this->assertSame('background', $navidad['display']);
        $this->assertTrue($navidad['allDay']);
        $this->assertSame('2026-12-26', $navidad['end']);
        $this->assertCount(2, collect($eventos)->where('title', 'Corte')->where('display', 'background')); // una franja por día
        $this->assertCount(2, collect($eventos)->where('title', '10:00–13:30 Corte')); // y su marca para la vista Mes
        $this->assertNull(collect($eventos)->firstWhere('title', 'Fuera'));
    }

    public function test_editar_y_eliminar(): void
    {
        $b = AgendaBloqueo::create(['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-25', 'motivo' => 'Navidad']);

        $this->getJson(route('calendario.bloqueos.show', $b))->assertOk()->assertJsonPath('todo_el_dia', true);
        $this->putJson(route('calendario.bloqueos.update', $b), ['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-26', 'todo_el_dia' => 1, 'motivo' => 'Navidad y después'])
            ->assertOk()->assertJsonPath('bloqueo.fecha_hasta', '2026-12-26');
        $this->deleteJson(route('calendario.bloqueos.destroy', $b))->assertOk();
        $this->assertNull(AgendaBloqueo::find($b->id));
    }

    public function test_permisos(): void
    {
        $b = AgendaBloqueo::create(['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-25', 'motivo' => 'Navidad']);
        $this->actingAsUsuarioConPermisos(['planificaciones.ver']);

        $this->getJson(route('calendario.bloqueos.eventos'))->assertOk();
        $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-26', 'todo_el_dia' => 1, 'motivo' => 'X'])->assertForbidden();
        $this->deleteJson(route('calendario.bloqueos.destroy', $b))->assertForbidden();
    }
}
