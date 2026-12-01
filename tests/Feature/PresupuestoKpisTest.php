<?php

namespace Tests\Feature;

use App\Models\Presupuesto;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * KPIs de Presupuestos (01/12/2026, diseño de la clienta): Total = Aceptados (incluye los convertidos
 * en venta) + Vencidos + Pendientes vigentes, respetando los filtros.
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

        $this->assertSame(5, $kpis['total']);
        $this->assertSame(2, $kpis['aceptados']);
        $this->assertSame(2, $kpis['vencidos']);
        $this->assertSame(1, $kpis['pendientes']);
        $this->assertSame($kpis['total'], $kpis['aceptados'] + $kpis['vencidos'] + $kpis['pendientes']);
    }
}
