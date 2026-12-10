<?php

namespace Tests\Feature;

use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión 10/12/2026: en el listado de Ventas, la columna `id` lleva el badge HTML de aviso de
 * Mercado Libre (cancelación/reembolso/mediación posterior, spec 063). El checkbox de selección
 * (spec 109) armaba su `data-id`/`aria-label` con ese `id` y el atributo se rompía: la fila mostraba
 * `" aria-label="Seleccionar venta 27002 ⚠ ">` como texto. Ahora usa `id_num`, siempre numérico.
 */
class VentasListadoIdConAvisoTest extends TestCase
{
    use RefreshDatabase;

    public function test_id_num_es_numerico_aunque_el_id_lleve_el_badge_de_aviso(): void
    {
        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);

        $venta = Venta::factory()->create();
        MercadoLibreOrden::create([
            'ml_order_id' => 'ML-AVISO', 'estado_ml' => 'cancelled', 'estado_orden' => 'cancelada',
            'estado_conversion' => 'requiere_atencion', 'motivo' => 'orden_cancelada',
            'motivo_detalle' => 'La orden fue cancelada en Mercado Libre después de facturarse',
            'fecha_creada' => now(), 'total' => 100, 'moneda' => 'ARS', 'comprador_ml_id' => '1',
            'venta_id' => $venta->id, 'sincronizada_en' => now(),
        ]);

        $fila = $this->getJson(route('ventas.data', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->json('data.0');

        $this->assertStringContainsString('fa-triangle-exclamation', (string) $fila['id'], 'El badge de aviso tiene que seguir en la columna Id.');
        $this->assertSame($venta->id, $fila['id_num']);
    }
}
