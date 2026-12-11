<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Spec 107, FR-011/SC-004 — CRÍTICO: ninguna operación sobre Planificaciones genera movimientos
 * de stock, movimientos de tesorería ni comprobantes fiscales. Es la garantía central del módulo
 * (research.md, principio rector "aditivo puro").
 */
class PlanificacionSinEfectosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    private function conteos(): array
    {
        return [
            'stock' => DB::table('movimientos_stock')->count(),
            'tesoreria' => DB::table('movimientos_tesoreria')->count(),
            'fiscales' => DB::table('comprobantes_fiscales')->count(),
        ];
    }

    public function test_crear_editar_completar_cancelar_y_eliminar_no_generan_efectos(): void
    {
        $venta = Venta::factory()->create();

        $antes = $this->conteos();

        // Crear
        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'envio',
            'fecha' => now()->toDateString(),
            'venta_ids' => [$venta->id],
        ]);
        $resp->assertCreated();
        $planificacion = Planificacion::first();

        // Editar
        $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'envio',
            'fecha' => now()->addDay()->toDateString(),
            'direccion' => 'Otra dirección',
            'venta_ids' => [$venta->id],
        ])->assertOk();

        // Completar (Realizada)
        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'realizada'])->assertOk();

        // Volver a pendiente y eliminar
        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'pendiente'])->assertOk();
        $this->deleteJson(route('planificaciones.destroy', $planificacion))->assertOk();

        // Cancelar (= eliminar, 10/12/2026), sobre otra planificación
        $otra = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $otra->ventas()->sync([$venta->id]);
        $this->patchJson(route('planificaciones.estado', $otra), ['estado' => 'cancelada'])->assertOk();

        $despues = $this->conteos();

        $this->assertSame($antes, $despues, 'Una operación sobre Planificaciones generó un efecto en stock/tesorería/fiscal — viola FR-011.');
    }

    /** Spec 120, FR-022: el catálogo de trabajos y su asignación tampoco generan efectos. */
    public function test_trabajos_rango_y_horario_no_generan_efectos(): void
    {
        $antes = $this->conteos();

        $alta = $this->postJson(route('planificaciones.trabajos.store'), ['nombre' => 'Instalación de termotanque'])->assertCreated();
        $trabajoId = $alta->json('trabajo.id');
        $this->patchJson(route('planificaciones.trabajos.update', $trabajoId), ['nombre' => 'Termotanque'])->assertOk();

        $this->postJson(route('planificaciones.store'), [
            'tipo' => 'instalacion', 'fecha' => '2026-12-14', 'fecha_hasta' => '2026-12-15',
            'todo_el_dia' => 0, 'hora' => '09:00', 'hora_hasta' => '13:00', 'trabajo_ids' => [$trabajoId],
        ])->assertCreated();
        $planificacion = Planificacion::first();

        $this->putJson(route('planificaciones.update', $planificacion), ['tipo' => 'envio', 'fecha' => '2026-12-21'])->assertOk();
        $this->deleteJson(route('planificaciones.trabajos.destroy', $trabajoId))->assertOk();
        $this->deleteJson(route('planificaciones.destroy', $planificacion))->assertOk();

        $this->assertSame($antes, $this->conteos(), 'Trabajos/rango/horario generaron un efecto en stock/tesorería/fiscal — viola FR-022.');
    }

    /** Spec 122, FR-010: vincular producto/técnico y pedir sugerencias tampoco generan efectos. */
    public function test_vinculo_y_sugerencias_no_generan_efectos(): void
    {
        $antes = $this->conteos();

        $producto = \App\Models\Producto::factory()->create();
        $tecnico = \App\Models\Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
        $trabajo = \App\Models\Trabajo::firstOrFail();
        $this->patchJson(route('planificaciones.trabajos.update', $trabajo), ['producto_id' => $producto->id, 'tecnico_id' => $tecnico->id])->assertOk();
        $this->getJson(route('planificaciones.trabajos.sugeridos', ['producto_ids' => [$producto->id]]))->assertOk();

        $this->assertSame($antes, $this->conteos(), 'Vincular trabajos o pedir sugerencias generó un efecto — viola FR-010 (spec 122).');
    }

    /** Spec 123, FR-016: bloqueos y horario de agenda tampoco generan efectos. */
    public function test_bloqueos_y_horario_no_generan_efectos(): void
    {
        $antes = $this->conteos();

        $id = $this->postJson(route('calendario.bloqueos.store'), ['fecha_desde' => '2026-12-25', 'todo_el_dia' => 1, 'motivo' => 'Navidad'])->assertCreated()->json('bloqueo.id');
        $this->deleteJson(route('calendario.bloqueos.destroy', $id))->assertOk();
        $this->putJson(route('configuracion.agenda.guardar'), ['franjas' => [1 => [['desde' => '08:00', 'hasta' => '13:30']]]])->assertOk();

        $this->assertSame($antes, $this->conteos(), 'La agenda generó un efecto en stock/tesorería/fiscal — viola FR-016 (spec 123).');
    }
}
