<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 11/12/2026 — las planificaciones que tenían un usuario como responsable pasan a la lista nueva:
 * Pompei2 → Tommy, Pompei1 → Tania, Juan → Juan I; cualquier otro usuario queda sin responsable.
 */
class MigracionResponsablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pasa_los_usuarios_a_los_responsables_indicados(): void
    {
        $migracion = require base_path('database/migrations/2026_12_11_100001_create_responsables_table.php');
        $migracion->down(); // vuelve a responsable_id → users

        $pompei2 = User::factory()->create(['name' => 'Pompei2sanitarios@gmail.com', 'email' => 'pompei2sanitarios@gmail.com']);
        $pompei1 = User::factory()->create(['name' => 'Pompei1sanitarios@gmail.com', 'email' => 'Pompei1sanitarios@gmail.com']);
        $juan = User::factory()->create(['name' => 'Juan', 'email' => 'juan@example.com']);
        $otro = User::factory()->create(['name' => 'Administrador', 'email' => 'admin@example.com']);

        $ids = [];
        foreach ([$pompei2, $pompei1, $juan, $otro] as $u) {
            $ids[] = DB::table('planificaciones')->insertGetId([
                'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-14', 'estado' => 'pendiente',
                'responsable_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $migracion->up();

        $nombres = array_map(fn ($id) => Planificacion::find($id)->responsable?->nombre, $ids);
        $this->assertSame(['Tommy', 'Tania', 'Juan I', null], $nombres);
    }
}
