<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaFranja;
use App\Models\Planificacion;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActuaComoUsuarioConPermisos;
use Tests\TestCase;

/** Spec 123, US4 / FR-002 — Configuración → Agenda. */
class HorarioAgendaConfigTest extends TestCase
{
    use ActuaComoUsuarioConPermisos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_horario_sembrado_lunes_a_sabado_mediodia(): void
    {
        $resp = $this->getJson(route('configuracion.agenda.mostrar'))->assertOk();

        foreach (range(1, 6) as $dia) {
            $this->assertSame([['desde' => '08:00', 'hasta' => '13:30']], $resp->json('franjas.'.$dia));
        }
        $this->assertSame([], $resp->json('franjas.7'));
    }

    public function test_guardar_dos_franjas_y_dia_vacio(): void
    {
        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => [
            1 => [['desde' => '14:00', 'hasta' => '18:00'], ['desde' => '08:00', 'hasta' => '12:00']],
            6 => [],
        ]])->assertOk()
            ->assertJsonPath('franjas.1.0.desde', '08:00')
            ->assertJsonPath('franjas.1.1.desde', '14:00');

        $this->assertSame(0, AgendaFranja::where('dia_semana', 6)->count());
        $this->assertSame(0, AgendaFranja::where('dia_semana', 2)->count(), 'Se guarda la semana entera.');
    }

    public function test_franjas_invalidas(): void
    {
        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => [1 => [['desde' => '08:00', 'hasta' => '12:00'], ['desde' => '11:00', 'hasta' => '15:00']]]])
            ->assertStatus(422)->assertJsonValidationErrors(['franjas.1.1.desde']);
        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => [2 => [['desde' => '12:00', 'hasta' => '10:00']]]])
            ->assertStatus(422)->assertJsonValidationErrors(['franjas.2.0.hasta']);
        $this->assertSame(6, AgendaFranja::count(), 'Con error no se toca lo guardado.');
    }

    public function test_avisa_cuantas_quedan_fuera(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => now()->next('Tuesday')->toDateString(), 'hora' => '11:00', 'estado' => 'pendiente']);

        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => [2 => [['desde' => '08:00', 'hasta' => '10:00']]]])
            ->assertOk()->assertJsonPath('fuera_de_horario', 1);
    }

    public function test_solo_admin(): void
    {
        $this->actingAsUsuarioConPermisos(['planificaciones.crear']);

        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => []])->assertForbidden();
    }
}
