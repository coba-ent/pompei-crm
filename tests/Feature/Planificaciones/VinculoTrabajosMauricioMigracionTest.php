<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Producto;
use App\Models\Tecnico;
use App\Models\Trabajo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Spec 122, FR-002 / SC-002 — la migración vincula los trabajos cargados el 10/12/2026 desde los
 * productos "… Mauricio" con la misma regla de nombres; no toca los que no coinciden.
 */
class VinculoTrabajosMauricioMigracionTest extends TestCase
{
    use RefreshDatabase;

    public function test_regla_de_nombres_igual_a_la_carga_del_10_12(): void
    {
        $this->assertSame('Colocación vanitory simple', Trabajo::nombreDesdeProducto('Colocacion vanitory simple Mauricio 30517 30517'));
        $this->assertSame('Visita para presupuesto', Trabajo::nombreDesdeProducto('Visita Mauricio p/presupuesto Mauricio 43135 43135'));
        $this->assertSame('Pegado y colocación de bacha simple (bajo mesada y sobre mesada)',
            Trabajo::nombreDesdeProducto('Pegado y colocacion de bacha simple (bajo mesada y sobre mesada) Mauricio 30515 30515'));
        $this->assertSame('Cambio multiple grif lavatorio 3ag (sacando anterior)',
            Trabajo::nombreDesdeProducto('Cambio multiple grif lavatorio 3ag Mauricio (sacando anterior) 42354 42354'));
    }

    public function test_vincula_producto_y_tecnico_mauricio(): void
    {
        $migracion = require base_path('database/migrations/2026_12_10_100001_vincular_trabajos_a_productos.php');
        $migracion->down();
        $this->assertFalse(Schema::hasColumn('trabajos', 'producto_id'));

        $mauricio = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
        $pVanitory = Producto::factory()->create(['nombre' => 'Colocacion vanitory simple Mauricio 30517 30517', 'activo' => true]);
        $pInactivo = Producto::factory()->create(['nombre' => 'ColocacionVanitory simple Más de 10 cuadras Mauricio', 'activo' => false]);
        $pSinTrabajo = Producto::factory()->create(['nombre' => 'Traslado Mauricio 38358 38358', 'activo' => true]);
        $tVanitory = Trabajo::create(['nombre' => 'Colocación vanitory simple']);
        $tInactivo = Trabajo::create(['nombre' => 'ColocaciónVanitory simple Más de 10 cuadras']);

        $migracion->up();

        $tVanitory->refresh();
        $this->assertSame($pVanitory->id, $tVanitory->producto_id);
        $this->assertSame($mauricio->id, $tVanitory->tecnico_id);
        $this->assertNull($tInactivo->fresh()->producto_id, 'Los productos inactivos no se vinculan.');
        $this->assertNull(Trabajo::where('nombre', 'Colocación de vanitory')->value('producto_id'), 'Un trabajo sin producto coincidente queda sin vínculo.');
        $this->assertSame(0, Trabajo::where('producto_id', $pSinTrabajo->id)->count());
        $this->assertSame(0, Trabajo::where('producto_id', $pInactivo->id)->count());
    }

    public function test_sin_tecnico_mauricio_vincula_solo_el_producto(): void
    {
        $migracion = require base_path('database/migrations/2026_12_10_100001_vincular_trabajos_a_productos.php');
        $migracion->down();

        $p = Producto::factory()->create(['nombre' => 'Colocacion tabla inodoro Mauricio 30624 30624', 'activo' => true]);
        $t = Trabajo::create(['nombre' => 'Colocación tabla inodoro']);

        $migracion->up();

        $this->assertSame($p->id, $t->fresh()->producto_id);
        $this->assertNull($t->fresh()->tecnico_id);
    }
}
