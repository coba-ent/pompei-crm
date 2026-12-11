<?php

namespace Tests\Feature\Agenda;

use App\Models\AgendaBloqueo;
use App\Models\Cliente;
use App\Models\Deposito;
use App\Models\Planificacion;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Stock;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Spec 123, FR-011/FR-013 — la regla de agenda en los puntos de alta y edición de planificaciones.
 */
class PlanificacionDisponibilidadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        AgendaBloqueo::create(['fecha_desde' => '2026-12-25', 'fecha_hasta' => '2026-12-25', 'motivo' => 'Navidad']);
    }

    public function test_alta_rechaza_fuera_de_horario_domingo_y_bloqueo(): void
    {
        $this->postJson(route('planificaciones.store'), ['tipo' => 'instalacion', 'fecha' => '2026-12-22', 'todo_el_dia' => 0, 'hora' => '15:00'])
            ->assertStatus(422)->assertJsonPath('errors.hora.0', 'Martes 22/12/2026: fuera del horario de trabajo (de 08:00 a 13:30).');
        $this->postJson(route('planificaciones.store'), ['tipo' => 'instalacion', 'fecha' => '2026-12-27'])
            ->assertStatus(422)->assertJsonPath('errors.fecha.0', 'El domingo 27/12/2026 no se trabaja.');
        $this->postJson(route('planificaciones.store'), ['tipo' => 'instalacion', 'fecha' => '2026-12-25'])
            ->assertStatus(422)->assertJsonPath('errors.fecha.0', 'El 25/12/2026 está bloqueado: Navidad.');

        $this->postJson(route('planificaciones.store'), ['tipo' => 'instalacion', 'fecha' => '2026-12-22', 'todo_el_dia' => 0, 'hora' => '09:00', 'hora_hasta' => '12:00'])
            ->assertCreated();
    }

    public function test_mover_a_un_dia_bloqueado_se_rechaza_pero_editar_sin_mover_no(): void
    {
        $p = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-25', 'estado' => 'pendiente']); // quedó adentro del bloqueo

        // Editar notas sin mover: se acepta.
        $this->putJson(route('planificaciones.update', $p), ['tipo' => 'instalacion', 'fecha' => '2026-12-25', 'notas' => 'Llamar antes'])->assertOk();
        // Cambiar el estado: se acepta.
        $this->patchJson(route('planificaciones.estado', $p), ['estado' => 'realizada'])->assertOk();

        $otra = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-22', 'estado' => 'pendiente']);
        $this->putJson(route('planificaciones.update', $otra), ['tipo' => 'instalacion', 'fecha' => '2026-12-25'])
            ->assertStatus(422)->assertJsonValidationErrors(['fecha']);
        // El arrastre manda el horario: a una franja de la tarde, rechazado.
        $this->putJson(route('planificaciones.update', $otra), ['tipo' => 'instalacion', 'fecha' => '2026-12-23', 'todo_el_dia' => 0, 'hora' => '16:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['hora']);
    }

    public function test_nueva_venta_con_planificacion_bloqueada_no_guarda_la_venta(): void
    {
        $cliente = Cliente::factory()->create();
        $deposito = Deposito::create(['nombre' => 'Principal', 'activo' => true]);
        $producto = Producto::factory()->create(['tipo' => 'producto', 'costo' => 100]);
        Stock::create(['producto_id' => $producto->id, 'deposito_id' => $deposito->id, 'cantidad' => 10]);

        $this->postJson(route('ventas.store'), [
            'submit_token' => (string) Str::uuid(), 'cliente_id' => $cliente->id, 'deposito_id' => $deposito->id,
            'fecha_emision' => '2026-12-10', 'tipo_comprobante' => 'B',
            'items' => [['producto_id' => $producto->id, 'descripcion' => 'X', 'cantidad' => 1, 'precio_unitario' => 100, 'iva_pct' => '21']],
            'planificacion' => ['tipo' => 'instalacion', 'fecha' => '2026-12-25'],
        ])->assertStatus(422)->assertJsonValidationErrors(['planificacion.fecha']);

        $this->assertSame(0, Venta::count());
    }
}
