<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Producto;
use App\Models\Rol;
use App\Models\Tecnico;
use App\Models\Trabajo;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActuaComoUsuarioConPermisos;
use Tests\TestCase;

/**
 * Spec 122, US1/US2 — `GET planificaciones/trabajos/sugeridos`: trabajos de los productos de una venta
 * (o de una lista de productos, Nueva Venta) y técnico común activo (contracts/trabajos-api.md).
 */
class TrabajosSugeridosTest extends TestCase
{
    use ActuaComoUsuarioConPermisos;
    use RefreshDatabase;

    private Tecnico $mauricio;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        $this->mauricio = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
    }

    private function trabajoConProducto(string $nombre, ?Tecnico $tecnico = null): array
    {
        $producto = Producto::factory()->create(['nombre' => $nombre.' Mauricio']);
        $trabajo = Trabajo::create(['nombre' => $nombre, 'producto_id' => $producto->id, 'tecnico_id' => $tecnico?->id]);

        return [$producto, $trabajo];
    }

    private function ventaCon(array $productos): Venta
    {
        $venta = Venta::factory()->create();
        foreach ($productos as $p) {
            $venta->items()->create(['producto_id' => $p->id, 'descripcion' => $p->nombre, 'cantidad' => 1,
                'precio_unitario' => 100, 'subtotal' => 100, 'subtotal_con_iva' => 121]);
        }

        return $venta;
    }

    public function test_por_venta_devuelve_sus_trabajos_ordenados_sin_repetir_y_el_tecnico_comun(): void
    {
        [$pVanitory] = $this->trabajoConProducto('Colocación vanitory simple', $this->mauricio);
        [$pTabla] = $this->trabajoConProducto('Colocación tabla inodoro', $this->mauricio);
        [$pOtro] = $this->trabajoConProducto('Visita para presupuesto', $this->mauricio);
        $suelto = Producto::factory()->create(['nombre' => 'Vanitory 60 cm']); // sin trabajo vinculado
        $venta = $this->ventaCon([$pVanitory, $pTabla, $pTabla, $suelto]);
        $this->ventaCon([$pOtro]); // otra venta, no se mezcla

        $resp = $this->getJson(route('planificaciones.trabajos.sugeridos', ['venta_ids' => [$venta->id]]))->assertOk();

        $this->assertSame(['Colocación tabla inodoro', 'Colocación vanitory simple'], array_column($resp->json('trabajos'), 'nombre'));
        $this->assertSame($this->mauricio->id, $resp->json('tecnico.id'));
    }

    public function test_por_productos_para_nueva_venta(): void
    {
        [$pVanitory, $tVanitory] = $this->trabajoConProducto('Colocación vanitory simple');

        $resp = $this->getJson(route('planificaciones.trabajos.sugeridos', ['producto_ids' => [$pVanitory->id]]))->assertOk();

        $this->assertSame([$tVanitory->id], array_column($resp->json('trabajos'), 'id'));
        $this->assertNull($resp->json('tecnico'));
    }

    public function test_sin_parametros_o_sin_coincidencias_devuelve_vacio(): void
    {
        $this->getJson(route('planificaciones.trabajos.sugeridos'))->assertOk()
            ->assertExactJson(['trabajos' => [], 'tecnico' => null]);

        $venta = $this->ventaCon([Producto::factory()->create()]);
        $this->getJson(route('planificaciones.trabajos.sugeridos', ['venta_ids' => [$venta->id]]))->assertOk()
            ->assertExactJson(['trabajos' => [], 'tecnico' => null]);
    }

    public function test_tecnicos_distintos_no_precargan_ninguno(): void
    {
        $otro = Tecnico::create(['nombre' => 'Juan', 'activo' => true]);
        [$a] = $this->trabajoConProducto('Colocación vanitory simple', $this->mauricio);
        [$b] = $this->trabajoConProducto('Colocación tabla inodoro', $otro);

        $resp = $this->getJson(route('planificaciones.trabajos.sugeridos', ['producto_ids' => [$a->id, $b->id]]))->assertOk();

        $this->assertCount(2, $resp->json('trabajos'));
        $this->assertNull($resp->json('tecnico'));
    }

    public function test_trabajos_sin_tecnico_no_impiden_el_comun(): void
    {
        [$a] = $this->trabajoConProducto('Colocación vanitory simple', $this->mauricio);
        [$b] = $this->trabajoConProducto('Colocación tabla inodoro');

        $this->getJson(route('planificaciones.trabajos.sugeridos', ['producto_ids' => [$a->id, $b->id]]))
            ->assertOk()->assertJsonPath('tecnico.nombre', 'Mauricio');
    }

    public function test_tecnico_inactivo_no_se_precarga(): void
    {
        $this->mauricio->update(['activo' => false]);
        [$a] = $this->trabajoConProducto('Colocación vanitory simple', $this->mauricio);

        $this->getJson(route('planificaciones.trabajos.sugeridos', ['producto_ids' => [$a->id]]))
            ->assertOk()->assertJsonPath('tecnico', null);
    }

    public function test_requiere_permiso_de_ver_planificaciones(): void
    {
        $this->actingAsUsuarioConPermisos(['ventas.ver']);

        $this->getJson(route('planificaciones.trabajos.sugeridos'))->assertForbidden();
    }
}
