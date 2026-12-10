<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Spec 120, US4 / FR-021 / SC-003 — la migración conserva las planificaciones existentes: fecha →
 * desde y hasta, hora → hora desde, sin hora ⇒ todo el día, sin trabajos. Y `down()` vuelve al
 * esquema anterior.
 */
class MigracionRangoPlanificacionesTest extends TestCase
{
    use RefreshDatabase;

    private function migracion(): object
    {
        return require base_path('database/migrations/2026_12_09_100001_rango_y_trabajos_en_planificaciones.php');
    }

    public function test_conserva_las_planificaciones_existentes(): void
    {
        $migracion = $this->migracion();
        $migracion->down();

        $this->assertFalse(Schema::hasColumn('planificaciones', 'fecha_hasta'));
        $this->assertFalse(Schema::hasTable('trabajos'));

        $ahora = now();
        $conHora = DB::table('planificaciones')->insertGetId([
            'tipo' => 'instalacion', 'fecha' => '2026-12-10', 'hora' => '15:30:00', 'estado' => 'pendiente',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        $sinHora = DB::table('planificaciones')->insertGetId([
            'tipo' => 'envio', 'fecha' => '2026-12-11', 'hora' => null, 'estado' => 'realizada',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        $migracion->up();

        $a = Planificacion::findOrFail($conHora);
        $this->assertSame('2026-12-10', $a->fecha->format('Y-m-d'));
        $this->assertSame('2026-12-10', $a->fecha_hasta->format('Y-m-d'));
        $this->assertSame('15:30', substr((string) $a->hora, 0, 5));
        $this->assertNull($a->hora_hasta);
        $this->assertFalse($a->esTodoElDia());
        $this->assertSame(0, $a->trabajos()->count());

        $b = Planificacion::findOrFail($sinHora);
        $this->assertSame('2026-12-11', $b->fecha_hasta->format('Y-m-d'));
        $this->assertTrue($b->esTodoElDia());
        $this->assertSame('realizada', $b->estado);

        $this->assertSame(2, DB::table('trabajos')->count());
    }
}
