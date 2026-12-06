<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Tecnico;
use App\Models\Transportista;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 108 — endpoint de sólo lectura para el modal "Ver" del Calendario: distinto contrato del
 * show() que usa el formulario de edición (acá van etiquetas ya resueltas, no ids crudos).
 */
class PlanificacionDetalleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_detalle_de_instalacion_con_tecnico_y_venta(): void
    {
        $tecnico = Tecnico::create(['nombre' => 'Juan', 'telefono' => '11-2233', 'especialidad' => 'Gasista', 'activo' => true]);
        $venta = Venta::factory()->create();
        $p = Planificacion::create([
            'tipo' => 'instalacion', 'fecha' => '2026-09-20', 'hora' => '14:30',
            'estado' => 'pendiente', 'direccion' => 'Av. Siempre Viva 742', 'notas' => 'Traer escalera',
            'tecnico_id' => $tecnico->id,
        ]);
        $p->ventas()->sync([$venta->id]);

        $resp = $this->getJson(route('planificaciones.detalle', $p));

        $resp->assertOk();
        $resp->assertJsonPath('tipo_label', 'Instalación');
        $resp->assertJsonPath('estado_label', 'Pendiente');
        $resp->assertJsonPath('fecha_ar', '20/09/2026');
        $resp->assertJsonPath('hora', '14:30');
        $resp->assertJsonPath('direccion', 'Av. Siempre Viva 742');
        $resp->assertJsonPath('tecnico.nombre', 'Juan');
        $resp->assertJsonPath('tecnico.especialidad', 'Gasista');
        $resp->assertJsonPath('transportista', null);
        $this->assertCount(1, $resp->json('ventas'));
        $resp->assertJsonPath('ventas.0.id', $venta->id);
    }

    public function test_detalle_de_envio_sin_ventas(): void
    {
        $transportista = Transportista::create(['nombre' => 'Transportes Díaz']);
        $p = Planificacion::create([
            'tipo' => 'envio', 'fecha' => '2026-09-21', 'estado' => 'pendiente',
            'transportista_id' => $transportista->id,
        ]);

        $resp = $this->getJson(route('planificaciones.detalle', $p));

        $resp->assertOk();
        $resp->assertJsonPath('transportista.nombre', 'Transportes Díaz');
        $resp->assertJsonPath('tecnico', null);
        $resp->assertJsonPath('hora', null);
        $this->assertCount(0, $resp->json('ventas'));
    }
}
