<?php

namespace Tests\Feature\Calendario;

use App\Models\Permiso;
use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 108, T007 — el endpoint `calendario/eventos` es lo único que agrega esta spec. Se testea el
 * dato que se le entrega a FullCalendar (research.md): rango, agrupación única por planificación
 * (FR-006/SC-005), `allDay` según haya hora, filtros y bloqueo por permiso (FR-020).
 */
class CalendarioEventosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_devuelve_solo_los_eventos_del_rango_visible(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-09-10', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-09-25', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-10-05', 'estado' => 'pendiente']);

        $resp = $this->getJson(route('calendario.eventos', ['start' => '2026-09-01', 'end' => '2026-10-01']));

        $resp->assertOk();
        $this->assertCount(2, $resp->json());
    }

    public function test_una_planificacion_con_varias_ventas_es_un_solo_evento(): void
    {
        // Venta::factory()->count(N)->create() colisiona en nro_comprobante (ver
        // PlanificacionVentasMultiplesTest); se crean de a una para evitarlo.
        $ventas = collect(range(1, 5))->map(fn () => Venta::factory()->create());
        $planificacion = Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-09-24', 'estado' => 'pendiente']);
        $planificacion->ventas()->sync($ventas->pluck('id'));

        $resp = $this->getJson(route('calendario.eventos', ['start' => '2026-09-01', 'end' => '2026-10-01']));

        $resp->assertOk();
        $this->assertCount(1, $resp->json());
        $this->assertSame(5, $resp->json()[0]['extendedProps']['ventas_count']);
        $this->assertStringContainsString('5 ventas', $resp->json()[0]['title']);
    }

    public function test_all_day_es_verdadero_sin_hora_y_falso_con_hora(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-09-10', 'hora' => null, 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-09-11', 'hora' => '09:30', 'estado' => 'pendiente']);

        $resp = $this->getJson(route('calendario.eventos', ['start' => '2026-09-01', 'end' => '2026-10-01']));

        $eventos = collect($resp->json())->keyBy('id');
        $sinHora = $eventos->firstWhere('allDay', true);
        $conHora = $eventos->firstWhere('allDay', false);

        $this->assertNotNull($sinHora);
        $this->assertSame('2026-09-10', $sinHora['start']);
        $this->assertNotNull($conHora);
        $this->assertSame('2026-09-11T09:30', $conHora['start']);
    }

    public function test_filtra_por_tipo_y_estado(): void
    {
        Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-09-10', 'estado' => 'pendiente']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-09-11', 'estado' => 'realizada']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-09-12', 'estado' => 'cancelada']);

        $resp = $this->getJson(route('calendario.eventos', [
            'start' => '2026-09-01', 'end' => '2026-10-01',
            'tipo' => ['envio'], 'estado' => ['realizada'],
        ]));

        $resp->assertOk();
        $this->assertCount(1, $resp->json());
        $this->assertSame('realizada', $resp->json()[0]['extendedProps']['estado']);
    }

    public function test_bloquea_sin_el_permiso_de_ver_planificaciones(): void
    {
        $usuario = User::factory()->create();
        Permiso::query()->delete(); // usuario sin rol ni permisos

        $resp = $this->actingAs($usuario)->getJson(route('calendario.eventos', ['start' => '2026-09-01', 'end' => '2026-10-01']));

        $resp->assertForbidden();
    }
}
