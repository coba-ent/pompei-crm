<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Planificacion;
use App\Models\Rol;
use App\Models\Trabajo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActuaComoUsuarioConPermisos;
use Tests\TestCase;

/**
 * Spec 120, US1 — catálogo de Trabajos a realizar (contracts/trabajos-api.md): opciones, alta sin
 * duplicar (FR-006), renombre, borrado bloqueado si está en uso (FR-005) y permisos (FR-023).
 */
class TrabajoAbmTest extends TestCase
{
    use ActuaComoUsuarioConPermisos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    public function test_la_migracion_siembra_los_dos_trabajos_de_ejemplo(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Colocación de vanitory', 'Cambio de filtro'],
            Trabajo::pluck('nombre')->all(),
        );
    }

    public function test_opciones_en_orden_alfabetico_con_uso(): void
    {
        $resp = $this->getJson(route('planificaciones.trabajos.opciones'))->assertOk();

        $this->assertSame(['Cambio de filtro', 'Colocación de vanitory'], array_column($resp->json('data'), 'nombre'));
        $this->assertSame(0, $resp->json('data.0.en_uso'));
    }

    public function test_alta_crea_y_recorta_espacios(): void
    {
        $this->postJson(route('planificaciones.trabajos.store'), ['nombre' => '  Instalación de termotanque  '])
            ->assertCreated()
            ->assertJsonPath('trabajo.nombre', 'Instalación de termotanque');

        $this->assertSame(3, Trabajo::count());
    }

    public function test_alta_con_nombre_repetido_sin_distinguir_mayusculas_devuelve_el_existente(): void
    {
        $existente = Trabajo::where('nombre', 'Colocación de vanitory')->firstOrFail();

        $this->postJson(route('planificaciones.trabajos.store'), ['nombre' => ' colocación DE VANITORY '])
            ->assertOk()
            ->assertJsonPath('trabajo.id', $existente->id);

        $this->assertSame(2, Trabajo::count());
    }

    public function test_alta_sin_nombre_falla(): void
    {
        $this->postJson(route('planificaciones.trabajos.store'), ['nombre' => '   '])
            ->assertStatus(422)->assertJsonValidationErrors(['nombre']);
    }

    public function test_renombrar_y_rechazar_nombre_de_otro(): void
    {
        $filtro = Trabajo::where('nombre', 'Cambio de filtro')->firstOrFail();

        $this->patchJson(route('planificaciones.trabajos.update', $filtro), ['nombre' => 'Cambio de filtro de agua'])
            ->assertOk()->assertJsonPath('trabajo.nombre', 'Cambio de filtro de agua');

        $this->patchJson(route('planificaciones.trabajos.update', $filtro), ['nombre' => 'COLOCACIÓN de vanitory'])
            ->assertStatus(422)->assertJsonValidationErrors(['nombre']);

        // Cambiar sólo mayúsculas del propio nombre no choca consigo mismo.
        $this->patchJson(route('planificaciones.trabajos.update', $filtro), ['nombre' => 'cambio de filtro de agua'])
            ->assertOk();
    }

    public function test_eliminar_sin_uso_y_bloquear_si_esta_en_uso(): void
    {
        $vanitory = Trabajo::where('nombre', 'Colocación de vanitory')->firstOrFail();
        $filtro = Trabajo::where('nombre', 'Cambio de filtro')->firstOrFail();

        $p = Planificacion::create(['tipo' => 'instalacion', 'fecha' => '2026-12-14', 'estado' => 'cancelada']);
        $p->trabajos()->sync([$vanitory->id]);

        $this->deleteJson(route('planificaciones.trabajos.destroy', $vanitory))
            ->assertStatus(409)->assertJsonPath('ok', false);
        $this->assertNotNull(Trabajo::find($vanitory->id));

        $this->deleteJson(route('planificaciones.trabajos.destroy', $filtro))->assertOk();
        $this->assertNull(Trabajo::find($filtro->id));
    }

    public function test_sin_permiso_de_crear_planificaciones_no_administra_la_lista(): void
    {
        $this->actingAsUsuarioConPermisos(['planificaciones.ver']);
        $trabajo = Trabajo::firstOrFail();

        $this->getJson(route('planificaciones.trabajos.opciones'))->assertOk();
        $this->postJson(route('planificaciones.trabajos.store'), ['nombre' => 'X'])->assertForbidden();
        $this->patchJson(route('planificaciones.trabajos.update', $trabajo), ['nombre' => 'X'])->assertForbidden();
        $this->deleteJson(route('planificaciones.trabajos.destroy', $trabajo))->assertForbidden();
    }
}
