<?php

namespace Tests\Feature\Calendario;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Tecnico;
use App\Models\Trabajo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 120 — eventos del Calendario con rango y horario (FR-011, FR-018) y trabajos en el título
 * (FR-008).
 */
class CalendarioRangoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    /** @return array<int, array<string, mixed>> */
    private function eventos(string $start, string $end): array
    {
        return $this->getJson(route('calendario.eventos', ['start' => $start, 'end' => $end]))->assertOk()->json();
    }

    public function test_evento_de_varios_dias_es_de_dia_completo_con_end_exclusivo(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-15', 'estado' => 'pendiente']);

        $ev = $this->eventos('2026-12-01', '2027-01-01')[0];

        $this->assertTrue($ev['allDay']);
        $this->assertSame('2026-12-14', $ev['start']);
        $this->assertSame('2026-12-16', $ev['end']);
    }

    public function test_aparece_mirando_solo_su_ultimo_dia_y_no_si_termino_antes(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-15', 'estado' => 'pendiente']);

        $this->assertCount(1, $this->eventos('2026-12-15', '2026-12-16')); // vista día del 15
        $this->assertCount(0, $this->eventos('2026-12-16', '2026-12-17'));
        $this->assertCount(0, $this->eventos('2026-12-13', '2026-12-14')); // end exclusivo
    }

    public function test_un_dia_con_horario_ocupa_su_franja(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'hora' => '09:00', 'hora_hasta' => '13:00', 'estado' => 'pendiente']);

        $ev = $this->eventos('2026-12-14', '2026-12-15')[0];

        $this->assertFalse($ev['allDay']);
        $this->assertSame('2026-12-14T09:00', $ev['start']);
        $this->assertSame('2026-12-14T13:00', $ev['end']);
    }

    public function test_varios_dias_con_horario_lo_escribe_en_el_titulo(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-15', 'hora' => '09:00', 'hora_hasta' => '17:00', 'estado' => 'pendiente']);

        $ev = $this->eventos('2026-12-01', '2027-01-01')[0];

        $this->assertTrue($ev['allDay']);
        $this->assertStringStartsWith('9 a 17', $ev['title']);
        $this->assertStringNotContainsString('Instalación', $ev['title']);
    }

    public function test_titulo_arranca_con_el_horario_y_solo_nombra_el_tipo_si_no_es_instalacion(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'hora' => '13:00', 'hora_hasta' => '19:00', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-12-15', 'hora' => '09:30', 'hora_hasta' => '13:00', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-16', 'hora' => '08:00', 'estado' => 'pendiente']);

        $titulos = collect($this->eventos('2026-12-14', '2026-12-17'))->pluck('title')->all();

        $this->assertSame(['13 a 19', '9:30 a 13 · Envío', '8 hs'], $titulos);
    }

    public function test_titulo_con_tecnico_y_trabajos_en_orden_alfabetico(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'activo' => true]);
        $p = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'tecnico_id' => $tecnico->id, 'estado' => 'pendiente']);
        $p->trabajos()->sync(Trabajo::pluck('id')->all());

        $ev = $this->eventos('2026-12-14', '2026-12-15')[0];

        $this->assertSame('Todo el día — Juan · Cambio de filtro, Colocación de vanitory', $ev['title']);
        $this->assertSame(['Cambio de filtro', 'Colocación de vanitory'], $ev['extendedProps']['trabajos']);
    }

    public function test_todo_el_dia_va_en_rojo_y_medio_dia_conserva_el_color_del_tipo(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-12-15', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-16', 'hora' => '13:00', 'hora_hasta' => '19:00', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-17', 'fecha_hasta' => '2026-12-18', 'hora' => '09:00', 'estado' => 'pendiente']);

        $clases = collect($this->eventos('2026-12-14', '2026-12-19'))->pluck('className')->all();

        $this->assertSame([
            'evt-instalacion evt-pendiente evt-todo-dia',
            'evt-envio evt-pendiente evt-todo-dia',
            'evt-instalacion evt-pendiente',
            'evt-instalacion evt-pendiente',
        ], $clases);
    }
}
