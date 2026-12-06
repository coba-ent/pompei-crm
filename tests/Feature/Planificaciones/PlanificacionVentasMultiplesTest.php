<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 107, US4/US5 — relación M:N Planificación<->Venta: un reparto agrupa varias ventas, se
 * pueden agregar/quitar sin recrear el evento, y un evento sin ventas sobrevive.
 */
class PlanificacionVentasMultiplesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    /** @return \Illuminate\Support\Collection<int, Venta> */
    private function crearVentas(int $cantidad): \Illuminate\Support\Collection
    {
        // Venta::factory()->count(N)->create() colisiona en nro_comprobante porque
        // siguienteNroComprobante() se evalúa antes del create() de cada fila (no es un problema
        // de esta spec); se crean de a una para evitarlo.
        return collect(range(1, $cantidad))->map(fn () => Venta::factory()->create());
    }

    public function test_un_evento_con_n_ventas_aparece_asociado_a_las_n(): void
    {
        $ventas = $this->crearVentas(3);

        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'envio',
            'fecha' => now()->toDateString(),
            'venta_ids' => $ventas->pluck('id')->all(),
        ]);
        $resp->assertCreated();

        $planificacion = Planificacion::first();

        foreach ($ventas as $venta) {
            $this->assertTrue($venta->fresh()->planificaciones->contains('id', $planificacion->id));
        }
        $this->assertSame(3, $planificacion->ventas()->count());
    }

    public function test_quitar_una_venta_deja_el_resto_intacto(): void
    {
        $ventas = $this->crearVentas(3);
        $planificacion = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $planificacion->ventas()->sync($ventas->pluck('id')->all());

        $restantes = $ventas->take(2)->pluck('id')->all();

        $resp = $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'envio',
            'fecha' => now()->toDateString(),
            'venta_ids' => $restantes,
        ]);
        $resp->assertOk();

        $planificacion->refresh();
        $this->assertSame(2, $planificacion->ventas()->count());
        $this->assertFalse($planificacion->ventas()->where('ventas.id', $ventas->last()->id)->exists());
    }

    public function test_evento_sin_ventas_sobrevive_y_no_se_borra_solo(): void
    {
        $venta = Venta::factory()->create();
        $planificacion = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $planificacion->ventas()->sync([$venta->id]);

        $resp = $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'envio',
            'fecha' => now()->toDateString(),
            'venta_ids' => [],
        ]);
        $resp->assertOk();

        $this->assertDatabaseHas('planificaciones', ['id' => $planificacion->id]);
        $this->assertSame(0, $planificacion->fresh()->ventas()->count());
    }

    public function test_la_misma_venta_no_se_asocia_dos_veces(): void
    {
        $venta = Venta::factory()->create();
        $planificacion = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);

        $planificacion->ventas()->sync([$venta->id]);
        $planificacion->ventas()->sync([$venta->id]);

        $this->assertSame(1, $planificacion->ventas()->count());
        $this->assertDatabaseCount('planificacion_venta', 1);
    }

    public function test_una_venta_puede_tener_varias_planificaciones(): void
    {
        $venta = Venta::factory()->create();

        $envio = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $instalacion = Planificacion::create(['tipo' => 'instalacion', 'fecha' => now()->addDay()->toDateString(), 'estado' => 'pendiente']);

        $envio->ventas()->sync([$venta->id]);
        $instalacion->ventas()->sync([$venta->id]);

        $this->assertSame(2, $venta->planificaciones()->count());
    }

    public function test_evento_creado_sin_ninguna_venta_se_lista_y_edita_igual(): void
    {
        $resp = $this->postJson(route('planificaciones.store'), [
            'tipo' => 'otro',
            'fecha' => now()->toDateString(),
        ]);
        $resp->assertCreated();

        $planificacion = Planificacion::first();
        $this->assertSame(0, $planificacion->ventas()->count());

        $this->getJson(route('planificaciones.show', $planificacion))->assertOk()->assertJson(['ventas' => []]);

        $resp = $this->putJson(route('planificaciones.update', $planificacion), [
            'tipo' => 'otro',
            'fecha' => now()->toDateString(),
            'direccion' => 'Depósito central',
        ]);
        $resp->assertOk();
        $this->assertSame('Depósito central', $planificacion->fresh()->direccion);
    }

    public function test_listado_por_venta_id_devuelve_solo_las_de_esa_venta(): void
    {
        $ventaA = Venta::factory()->create();
        $ventaB = Venta::factory()->create();

        $planA = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $planA->ventas()->sync([$ventaA->id]);

        $planB = Planificacion::create(['tipo' => 'envio', 'fecha' => now()->toDateString(), 'estado' => 'pendiente']);
        $planB->ventas()->sync([$ventaB->id]);

        $resp = $this->getJson(route('planificaciones.data', ['venta_id' => $ventaA->id]));
        $resp->assertOk();

        $data = $resp->json('data');
        $ids = array_column($data, 'id');

        $this->assertContains($planA->id, $ids);
        $this->assertNotContains($planB->id, $ids);
    }
}
