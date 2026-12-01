<?php

namespace Tests\Feature;

use App\Models\Presupuesto;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * KPIs de Presupuestos (01/12/2026): las cuatro primeras tarjetas no se superponen y respetan los
 * filtros; Total Posibles = Pendientes vigentes + Aceptados sin venta.
 */
class PresupuestoKpisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_las_tarjetas_no_se_superponen_y_respetan_el_rango_de_emision(): void
    {
        $enRango = ['fecha_emision' => '2026-11-10'];

        Presupuesto::factory()->create($enRango + ['estado' => 'pendiente', 'fecha_validez' => now()->addDays(5)->toDateString(), 'total' => 100]);
        Presupuesto::factory()->create($enRango + ['estado' => 'pendiente', 'fecha_validez' => now()->subDays(5)->toDateString(), 'total' => 999]);
        Presupuesto::factory()->rechazado()->create($enRango + ['total' => 50]);
        Presupuesto::factory()->aceptado()->create($enRango + ['total' => 30]);
        Presupuesto::factory()->aceptado()->create($enRango + ['total' => 70, 'venta_id' => Venta::factory()->create()->id]);

        // Fuera del rango: un vencido viejo que antes se colaba en Vencidos/Rechazados.
        Presupuesto::factory()->create(['fecha_emision' => '2025-01-10', 'estado' => 'pendiente', 'fecha_validez' => '2025-01-25', 'total' => 500]);

        $kpis = $this->getJson(route('presupuestos.kpis', ['emision_desde' => '2026-11-01', 'emision_hasta' => '2026-11-30']))
            ->assertOk()->json();

        $kpis = $kpis['kpis'] ?? $kpis;

        $this->assertSame(1, $kpis['ventas']);
        $this->assertSame(2, $kpis['vencidos_rechazados']);
        $this->assertSame(1, $kpis['pendientes']);
        $this->assertSame(1, $kpis['aceptados']);
        $this->assertEqualsWithDelta(130.0, $kpis['total_posibles'], 0.01);
    }
}
