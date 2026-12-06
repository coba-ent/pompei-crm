<?php

namespace Tests\Feature;

use App\Models\Planificacion;
use App\Models\Remito;
use App\Models\Transportista;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Editar/eliminar Transportista (spec 108): agregado para el select gestionable inline del modal
 * de Planificación (mismo patrón que Vendedor/Técnico). El alta al vuelo (`store`) es de la
 * spec 064 y ya tiene cobertura propia; acá sólo lo nuevo.
 */
class TransportistaAbmTest extends TestCase
{
    use RefreshDatabase;

    public function test_renombrar_transportista(): void
    {
        $t = Transportista::create(['nombre' => 'Transportes Díaz']);

        $resp = $this->patchJson(route('transportistas.update', $t), ['nombre' => 'Transportes Gómez']);

        $resp->assertOk();
        $this->assertSame('Transportes Gómez', $t->fresh()->nombre);
    }

    public function test_no_permite_nombre_duplicado_al_renombrar(): void
    {
        Transportista::create(['nombre' => 'Existente']);
        $t = Transportista::create(['nombre' => 'Otro']);

        $this->patchJson(route('transportistas.update', $t), ['nombre' => 'Existente'])
            ->assertStatus(422);
    }

    public function test_eliminar_transportista_sin_uso(): void
    {
        $t = Transportista::create(['nombre' => 'Sin uso']);

        $this->deleteJson(route('transportistas.destroy', $t))->assertOk();
        $this->assertDatabaseMissing('transportistas', ['id' => $t->id]);
    }

    public function test_no_se_puede_eliminar_transportista_con_remitos(): void
    {
        $t = Transportista::create(['nombre' => 'Con remito']);
        $venta = Venta::factory()->create();
        Remito::create(['venta_id' => $venta->id, 'fecha' => now()->toDateString(), 'transportista_id' => $t->id]);

        $resp = $this->deleteJson(route('transportistas.destroy', $t));

        $resp->assertStatus(409);
        $this->assertDatabaseHas('transportistas', ['id' => $t->id]);
    }

    public function test_no_se_puede_eliminar_transportista_con_planificaciones(): void
    {
        $t = Transportista::create(['nombre' => 'Con planificacion']);
        Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente', 'transportista_id' => $t->id]);

        $resp = $this->deleteJson(route('transportistas.destroy', $t));

        $resp->assertStatus(409);
        $this->assertDatabaseHas('transportistas', ['id' => $t->id]);
    }
}
