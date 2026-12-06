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

        // Cancelar
        $this->patchJson(route('planificaciones.estado', $planificacion), ['estado' => 'cancelada'])->assertOk();

        // Eliminar
        $this->deleteJson(route('planificaciones.destroy', $planificacion))->assertOk();

        $despues = $this->conteos();

        $this->assertSame($antes, $despues, 'Una operación sobre Planificaciones generó un efecto en stock/tesorería/fiscal — viola FR-011.');
    }
}
