<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 120, US2/US3 — rango de fechas (FR-009/FR-010/FR-012/FR-014) y horario con "Todo el día"
 * (FR-015/FR-016/FR-019), incluido el contrato viejo sin los campos nuevos.
 */
class PlanificacionRangoHorarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    /** @param  array<string, mixed>  $extra */
    private function alta(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('planificaciones.store'), array_merge(['tipo' => 'instalacion', 'fecha' => '2026-12-14'], $extra));
    }

    // ---- Rango (US2) ----

    public function test_sin_fecha_hasta_es_de_un_dia(): void
    {
        $this->alta([])->assertCreated();

        $this->assertSame('2026-12-14', Planificacion::first()->fecha_hasta->format('Y-m-d'));
    }

    public function test_rango_de_dos_dias(): void
    {
        $this->alta(['fecha_hasta' => '2026-12-15'])->assertCreated();
        $p = Planificacion::first();

        $this->assertSame('2026-12-15', $p->fecha_hasta->format('Y-m-d'));
        $this->getJson(route('planificaciones.detalle', $p))->assertJsonPath('fecha_ar', '14/12/2026 al 15/12/2026');
        $this->getJson(route('planificaciones.show', $p))->assertJsonPath('fecha_hasta', '2026-12-15');
    }

    public function test_fecha_hasta_anterior_falla_con_mensaje(): void
    {
        $this->alta(['fecha_hasta' => '2026-12-13'])
            ->assertStatus(422)
            ->assertJsonPath('errors.fecha_hasta.0', 'La fecha hasta no puede ser anterior a la fecha desde.');
    }

    public function test_limite_de_31_dias(): void
    {
        $this->alta(['fecha_hasta' => '2027-01-14'])->assertCreated(); // 31 días
        $this->alta(['fecha_hasta' => '2027-01-15'])
            ->assertStatus(422)
            ->assertJsonPath('errors.fecha_hasta.0', 'El rango no puede superar los 31 días.');
    }

    public function test_un_dia_muestra_una_sola_fecha(): void
    {
        $this->alta([])->assertCreated();

        $this->getJson(route('planificaciones.detalle', Planificacion::first()))->assertJsonPath('fecha_ar', '14/12/2026');
    }

    public function test_filtro_de_la_tabla_por_solapamiento(): void
    {
        $venta = Venta::factory()->create();
        $this->alta(['fecha' => '2026-12-10', 'fecha_hasta' => '2026-12-16', 'venta_ids' => [$venta->id]])->assertCreated(); // cruza el período
        $this->alta(['fecha' => '2026-12-01', 'venta_ids' => [$venta->id]])->assertCreated(); // antes
        $this->alta(['fecha' => '2026-12-21', 'venta_ids' => [$venta->id]])->assertCreated(); // después

        $resp = $this->getJson(route('planificaciones.data', [
            'venta_id' => $venta->id, 'desde' => '2026-12-15', 'hasta' => '2026-12-18',
            'draw' => 1, 'start' => 0, 'length' => 10,
        ]))->assertOk();

        $this->assertSame(1, $resp->json('recordsFiltered'));
        $this->assertSame('10/12/2026 al 16/12/2026', $resp->json('data.0.fecha_ar'));
    }

    public function test_editar_cambia_el_rango(): void
    {
        $this->alta([])->assertCreated();
        $p = Planificacion::first();

        $this->putJson(route('planificaciones.update', $p), ['tipo' => 'instalacion', 'fecha' => '2026-12-21', 'fecha_hasta' => '2026-12-22'])->assertOk();

        $p->refresh();
        $this->assertSame(['2026-12-21', '2026-12-22'], [$p->fecha->format('Y-m-d'), $p->fecha_hasta->format('Y-m-d')]);
    }

    // ---- Horario (US3) ----

    public function test_horario_desde_hasta(): void
    {
        $this->alta(['todo_el_dia' => 0, 'hora' => '09:00', 'hora_hasta' => '13:00'])->assertCreated();
        $p = Planificacion::first();

        $this->getJson(route('planificaciones.detalle', $p))
            ->assertJsonPath('horario_ar', '09:00 a 13:00')
            ->assertJsonPath('todo_el_dia', false);
        $this->getJson(route('planificaciones.show', $p))
            ->assertJsonPath('hora', '09:00')
            ->assertJsonPath('hora_hasta', '13:00');
    }

    public function test_solo_hora_desde(): void
    {
        $this->alta(['todo_el_dia' => 0, 'hora' => '09:00'])->assertCreated();

        $this->getJson(route('planificaciones.detalle', Planificacion::first()))->assertJsonPath('horario_ar', 'desde las 09:00');
    }

    public function test_todo_el_dia_descarta_las_horas(): void
    {
        $this->alta(['todo_el_dia' => 1, 'hora' => '09:00', 'hora_hasta' => '13:00'])->assertCreated();
        $p = Planificacion::first();

        $this->assertNull($p->hora);
        $this->assertNull($p->hora_hasta);
        $this->getJson(route('planificaciones.detalle', $p))
            ->assertJsonPath('horario_ar', 'Todo el día')
            ->assertJsonPath('todo_el_dia', true);
    }

    public function test_sin_todo_el_dia_la_hora_desde_es_obligatoria(): void
    {
        $this->alta(['todo_el_dia' => 0])
            ->assertStatus(422)
            ->assertJsonPath('errors.hora.0', 'Ingresá la hora desde o marcá Todo el día.');
    }

    public function test_hora_hasta_tiene_que_ser_posterior(): void
    {
        foreach (['09:00', '08:00'] as $hasta) {
            $this->alta(['todo_el_dia' => 0, 'hora' => '09:00', 'hora_hasta' => $hasta])
                ->assertStatus(422)
                ->assertJsonPath('errors.hora_hasta.0', 'La hora hasta tiene que ser posterior a la hora desde.');
        }
    }

    public function test_hora_hasta_sin_hora_desde_falla(): void
    {
        $this->alta(['hora_hasta' => '13:00'])->assertStatus(422)->assertJsonValidationErrors(['hora']);
    }

    public function test_contrato_viejo_sin_campos_nuevos_sigue_funcionando(): void
    {
        $this->alta([])->assertCreated(); // sin hora, sin todo_el_dia ⇒ todo el día
        $this->alta(['hora' => '10:30'])->assertCreated();

        [$a, $b] = Planificacion::orderBy('id')->get()->all();
        $this->assertTrue($a->esTodoElDia());
        $this->assertSame('10:30', substr((string) $b->hora, 0, 5));
        $this->assertSame('2026-12-14', $b->fecha_hasta->format('Y-m-d'));
    }
}
