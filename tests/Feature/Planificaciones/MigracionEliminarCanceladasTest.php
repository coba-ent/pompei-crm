<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 10/12/2026 — cancelar = eliminar: la migración borra las planificaciones que ya estaban
 * "canceladas" (con sus vínculos) y deja intactas las demás y las ventas.
 */
class MigracionEliminarCanceladasTest extends TestCase
{
    use RefreshDatabase;

    public function test_borra_solo_las_canceladas(): void
    {
        $venta = Venta::factory()->create();
        $cancelada = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-24', 'estado' => 'cancelada']);
        $cancelada->ventas()->sync([$venta->id]);
        $pendiente = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-24', 'estado' => 'pendiente']);
        $realizada = Planificacion::create(['tipo' => 'envio', 'fecha' => '2026-12-20', 'estado' => 'realizada']);

        (require base_path('database/migrations/2026_12_10_200001_eliminar_planificaciones_canceladas.php'))->up();

        $this->assertNull(Planificacion::find($cancelada->id));
        $this->assertNotNull(Planificacion::find($pendiente->id));
        $this->assertNotNull(Planificacion::find($realizada->id));
        $this->assertDatabaseCount('planificacion_venta', 0);
        $this->assertNotNull(Venta::find($venta->id));
    }
}
