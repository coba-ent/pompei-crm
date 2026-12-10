<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Producto;
use App\Models\Rol;
use App\Models\Tecnico;
use App\Models\Trabajo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 122, US3 — vincular un trabajo a su producto (único) y a un técnico desde "Editar lista".
 */
class TrabajoVinculoProductoTest extends TestCase
{
    use RefreshDatabase;

    private Trabajo $trabajo;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
        $this->trabajo = Trabajo::where('nombre', 'Cambio de filtro')->firstOrFail();
    }

    public function test_vincular_producto_y_tecnico_sin_mandar_el_nombre(): void
    {
        $producto = Producto::factory()->create(['nombre' => 'Colocacion filtro completo Mauricio']);
        $tecnico = Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);

        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['producto_id' => $producto->id])
            ->assertOk()->assertJsonPath('trabajo.producto.id', $producto->id)->assertJsonPath('trabajo.nombre', 'Cambio de filtro');
        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['tecnico_id' => $tecnico->id])
            ->assertOk()->assertJsonPath('trabajo.tecnico.nombre', 'Mauricio')->assertJsonPath('trabajo.producto.id', $producto->id);

        $fila = collect($this->getJson(route('planificaciones.trabajos.opciones'))->json('data'))->firstWhere('id', $this->trabajo->id);
        $this->assertSame($producto->id, $fila['producto']['id']);
        $this->assertSame($tecnico->id, $fila['tecnico']['id']);
    }

    public function test_quitar_el_vinculo(): void
    {
        $producto = Producto::factory()->create();
        $this->trabajo->update(['producto_id' => $producto->id]);

        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['producto_id' => null, 'tecnico_id' => null])->assertOk();

        $this->assertNull($this->trabajo->fresh()->producto_id);
    }

    public function test_un_producto_no_puede_estar_en_dos_trabajos(): void
    {
        $producto = Producto::factory()->create();
        $otro = Trabajo::where('nombre', 'Colocación de vanitory')->firstOrFail();
        $otro->update(['producto_id' => $producto->id]);

        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['producto_id' => $producto->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.producto_id.0', 'Ese producto ya está vinculado a «Colocación de vanitory».');
    }

    public function test_tecnico_inexistente_o_inactivo_falla(): void
    {
        $inactivo = Tecnico::create(['nombre' => 'Viejo', 'activo' => false]);

        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['tecnico_id' => 99999])
            ->assertStatus(422)->assertJsonValidationErrors(['tecnico_id']);
        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['tecnico_id' => $inactivo->id])
            ->assertStatus(422)->assertJsonValidationErrors(['tecnico_id']);
    }

    public function test_renombrar_sigue_funcionando(): void
    {
        $this->patchJson(route('planificaciones.trabajos.update', $this->trabajo), ['nombre' => 'Cambio de filtro de agua'])
            ->assertOk()->assertJsonPath('trabajo.nombre', 'Cambio de filtro de agua');
    }
}
