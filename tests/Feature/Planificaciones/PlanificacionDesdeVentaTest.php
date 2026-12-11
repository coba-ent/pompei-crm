<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Cliente;
use App\Models\Deposito;
use App\Models\Planificacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Stock;
use App\Models\Tecnico;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\ActuaComoUsuarioConPermisos;
use Tests\TestCase;

/**
 * Spec 107, US6 (ampliación 05/12/2026) — planificar desde la emisión de la Venta: el bloque
 * opcional `planificacion` de `POST ventas` se graba en la misma transacción que la venta
 * (FR-036), sin cambiar nada cuando no viene (FR-037), sin duplicar en el reintento (FR-038) y
 * sólo con permiso (FR-039).
 */
class PlanificacionDesdeVentaTest extends TestCase
{
    use ActuaComoUsuarioConPermisos;
    use RefreshDatabase;

    private Cliente $cliente;

    private Deposito $deposito;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);

        $this->cliente = Cliente::factory()->create();
        $this->deposito = Deposito::create(['nombre' => 'Principal', 'activo' => true]);
        $this->producto = Producto::factory()->create(['tipo' => 'producto', 'costo' => 100]);
        Stock::create(['producto_id' => $this->producto->id, 'deposito_id' => $this->deposito->id, 'cantidad' => 1000]);
    }

    /** @param  array<string, mixed>  $extra */
    private function datosVenta(array $extra = []): array
    {
        return array_merge([
            'submit_token' => (string) Str::uuid(),
            'cliente_id' => $this->cliente->id,
            'deposito_id' => $this->deposito->id,
            'fecha_emision' => '2026-12-05',
            'tipo_comprobante' => 'B',
            'items' => [[
                'producto_id' => $this->producto->id, 'descripcion' => 'Termotanque',
                'cantidad' => 1, 'precio_unitario' => 1000, 'iva_pct' => '21',
            ]],
        ], $extra);
    }

    public function test_venta_con_planificacion_crea_ambas_asociadas_y_pendiente(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => [
                'tipo' => 'instalacion', 'fecha' => '2026-12-10', 'hora' => '09:30',
                'direccion' => 'Calle 123', 'notas' => 'Timbre B', 'tecnico_id' => $tecnico->id,
            ],
        ]))->assertCreated();

        $venta = Venta::latest('id')->firstOrFail();
        $planificacion = Planificacion::firstOrFail();

        $this->assertSame('pendiente', $planificacion->estado);
        $this->assertSame('instalacion', $planificacion->tipo);
        $this->assertSame('2026-12-10', $planificacion->fecha->format('Y-m-d'));
        $this->assertSame($tecnico->id, $planificacion->tecnico_id);
        $this->assertSame('Calle 123', $planificacion->direccion);
        $this->assertSame([$venta->id], $planificacion->ventas()->pluck('ventas.id')->all());
        $this->assertSame(auth()->id(), $planificacion->creado_por_id);
    }

    public function test_planificacion_invalida_no_guarda_la_venta(): void
    {
        $ventasAntes = Venta::count();

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'instalacion', 'fecha' => '2026-12-10', 'hora' => '25:99'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion.hora']);

        $tecnico = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'envio', 'fecha' => '2026-12-10', 'tecnico_id' => $tecnico->id],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion.tecnico_id']);

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'instalacion'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion.fecha']);

        $this->assertSame($ventasAntes, Venta::count());
        $this->assertSame(0, Planificacion::count());
    }

    /** Spec 120: rango, horario y trabajos viajan en el bloque `planificacion` de la venta. */
    public function test_bloque_con_rango_horario_y_trabajos(): void
    {
        $trabajo = \App\Models\Trabajo::where('nombre', 'Cambio de filtro')->firstOrFail();

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => [
                'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-15',
                'todo_el_dia' => 0, 'hora' => '09:00', 'hora_hasta' => '13:00', 'trabajo_ids' => [$trabajo->id],
            ],
        ]))->assertCreated();

        $p = Planificacion::firstOrFail();
        $this->assertSame('2026-12-15', $p->fecha_hasta->format('Y-m-d'));
        $this->assertSame('09:00 a 13:00', $p->textoHorario());
        $this->assertSame([$trabajo->id], $p->trabajos()->pluck('trabajos.id')->all());
    }

    public function test_bloque_con_rango_invalido_no_guarda_la_venta(): void
    {
        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-13'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion.fecha_hasta']);

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'todo_el_dia' => 0],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion.hora']);

        $this->assertSame(0, Venta::count());
        $this->assertSame(0, Planificacion::count());
    }

    public function test_venta_sin_planificacion_no_crea_ninguna(): void
    {
        $this->postJson(route('ventas.store'), $this->datosVenta())
            ->assertCreated()
            ->assertJsonPath('ok', true);

        $this->assertSame(1, Venta::count());
        $this->assertSame(0, Planificacion::count());
    }

    public function test_reintento_con_el_mismo_token_no_duplica_la_planificacion(): void
    {
        $datos = $this->datosVenta([
            'planificacion' => ['tipo' => 'envio', 'fecha' => '2026-12-10'],
        ]);

        $this->postJson(route('ventas.store'), $datos)->assertCreated();
        $this->postJson(route('ventas.store'), $datos)->assertCreated();

        $this->assertSame(1, Venta::count());
        $this->assertSame(1, Planificacion::count());
    }

    public function test_usuario_sin_permiso_de_planificaciones_no_puede_mandar_el_bloque(): void
    {
        $this->actingAsUsuarioConPermisos(['ventas.ver']);

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'envio', 'fecha' => '2026-12-10'],
        ]))->assertStatus(422)->assertJsonValidationErrors(['planificacion']);

        $this->assertSame(0, Venta::count());
        $this->assertSame(0, Planificacion::count());

        // Sin el bloque, el mismo usuario emite la venta como siempre.
        $this->postJson(route('ventas.store'), $this->datosVenta())->assertCreated();
    }

    public function test_venta_ids_y_estado_dentro_del_bloque_se_ignoran(): void
    {
        $otra = Venta::factory()->create();

        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => [
                'tipo' => 'envio', 'fecha' => '2026-12-10',
                'estado' => 'realizada', 'venta_ids' => [$otra->id],
            ],
        ]))->assertCreated();

        $venta = Venta::latest('id')->firstOrFail();
        $planificacion = Planificacion::firstOrFail();

        $this->assertSame('pendiente', $planificacion->estado);
        $this->assertSame([$venta->id], $planificacion->ventas()->pluck('ventas.id')->all());
    }

    /** FR-040: la planificación no suma movimientos a los que ya genera la venta sola. */
    public function test_la_planificacion_no_agrega_efectos_a_los_de_la_venta(): void
    {
        $conteos = fn () => [
            'stock' => DB::table('movimientos_stock')->count(),
            'tesoreria' => DB::table('movimientos_tesoreria')->count(),
            'fiscales' => DB::table('comprobantes_fiscales')->count(),
        ];

        $c0 = $conteos();
        $this->postJson(route('ventas.store'), $this->datosVenta())->assertCreated();
        $c1 = $conteos();
        $this->postJson(route('ventas.store'), $this->datosVenta([
            'planificacion' => ['tipo' => 'envio', 'fecha' => '2026-12-10'],
        ]))->assertCreated();
        $c2 = $conteos();

        foreach (['stock', 'tesoreria', 'fiscales'] as $clave) {
            $this->assertSame($c1[$clave] - $c0[$clave], $c2[$clave] - $c1[$clave], "Efectos distintos en {$clave}");
        }
    }
}
