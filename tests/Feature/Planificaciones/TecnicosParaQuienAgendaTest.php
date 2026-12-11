<?php

namespace Tests\Feature\Planificaciones;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Tecnico;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión (11/12/2026, producción): un usuario que puede agendar planificaciones pero no tiene
 * acceso al ABM de Técnicos (ej. el usuario de ventas Pompei2) veía el select de técnico vacío —
 * Mauricio sólo aparecía para los administradores— y podía terminar creando un técnico duplicado.
 */
class TecnicosParaQuienAgendaTest extends TestCase
{
    use RefreshDatabase;

    private function usuarioQueAgenda(): User
    {
        $rol = Rol::create(['nombre' => 'Ventas', 'es_sistema' => false]);
        foreach (['planificaciones.ver', 'planificaciones.crear', 'planificaciones.editar'] as $codigo) {
            $p = Permiso::firstOrCreate(['codigo' => $codigo], ['descripcion' => $codigo, 'modulo' => 'planificaciones']);
            $rol->permisos()->attach($p->id);
        }
        $user = User::factory()->create();
        $user->roles()->attach($rol->id);

        return $user;
    }

    public function test_quien_agenda_ve_los_tecnicos_activos_sin_permiso_de_tecnicos(): void
    {
        Tecnico::create(['nombre' => 'Mauricio', 'activo' => true]);
        $this->actingAs($this->usuarioQueAgenda());

        $this->getJson(route('tecnicos.opciones'))
            ->assertOk()
            ->assertJsonPath('data.0.nombre', 'Mauricio');
    }

    public function test_sin_permiso_de_alta_no_puede_crear_tecnicos_ni_entrar_al_abm(): void
    {
        $this->actingAs($this->usuarioQueAgenda());

        $this->postJson(route('tecnicos.store'), ['nombre' => 'Mauricio'])->assertForbidden();
        $this->getJson(route('tecnicos.data'))->assertForbidden();
        $this->assertDatabaseCount('tecnicos', 0);
    }

    public function test_el_calendario_no_ofrece_crear_tecnico_sin_permiso(): void
    {
        $this->actingAs($this->usuarioQueAgenda());

        $this->get(route('calendario.index'))
            ->assertOk()
            ->assertSee('tecnicosCrear: false', false);
    }
}
