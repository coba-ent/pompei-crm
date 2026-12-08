<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 — US1: programar el seguimiento de un presupuesto con un botón. */
class ProgramarPresupuestoTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
        Http::fake();
    }

    private function url($p): string
    {
        return route('seguimientos.presupuesto.programar', $p);
    }

    public function test_contexto_trae_telefonos_vista_previa_y_puede_programar(): void
    {
        $p = $this->presupuestoPendiente();

        $this->getJson(route('seguimientos.presupuesto.contexto', $p))->assertOk()
            ->assertJsonPath('puede_programar', true)
            ->assertJsonPath('telefono_propuesto', '+5492494015745')
            ->assertJsonPath('programado', null)
            ->assertJsonPath('vista_previa.archivo_nombre', 'Presupuesto-'.$p->id.'.pdf')
            ->assertJsonPath('vista_previa.cuerpo', 'Hola Juan, por el presupuesto N° '.$p->id.' de hace 7 días.');
    }

    public function test_programar_en_48h_72h_7d_y_fecha(): void
    {
        foreach (['48h' => '2026-12-11 15:00:00', '72h' => '2026-12-12 15:00:00', '7d' => '2026-12-16 15:00:00'] as $cuando => $esperado) {
            $p = $this->presupuestoPendiente();
            $this->postJson($this->url($p), ['cuando' => $cuando, 'telefono' => '249 401-5745'])->assertOk()->assertJsonPath('ok', true);
            $s = Seguimiento::where('presupuesto_id', $p->id)->sole();
            $this->assertSame($esperado, $s->programado_para->format('Y-m-d H:i:s'));
            $this->assertSame(OrigenSeguimiento::Boton, $s->origen);
            $this->assertSame('+5492494015745', $s->telefono);
            $this->assertSame(auth()->id(), $s->creado_por_id);
        }

        $p = $this->presupuestoPendiente();
        $this->postJson($this->url($p), ['cuando' => 'fecha', 'fecha_hora' => '2026-12-20T11:30', 'telefono' => '2494015745', 'nombre_saludo' => 'Marta'])->assertOk();
        $s = Seguimiento::where('presupuesto_id', $p->id)->sole();
        $this->assertSame('2026-12-20 14:30:00', $s->programado_para->format('Y-m-d H:i:s'));
        $this->assertSame('Marta', $s->nombre_saludo);
    }

    public function test_fecha_pasada_rechazada(): void
    {
        $p = $this->presupuestoPendiente();
        $this->postJson($this->url($p), ['cuando' => 'fecha', 'fecha_hora' => '2026-12-01T10:00', 'telefono' => '2494015745'])->assertStatus(422);
        $this->assertSame(0, Seguimiento::count());
    }

    public function test_segundo_programado_devuelve_409_con_el_existente(): void
    {
        $p = $this->presupuestoPendiente();
        $this->postJson($this->url($p), ['cuando' => '7d', 'telefono' => '2494015745'])->assertOk();

        $this->postJson($this->url($p), ['cuando' => '48h', 'telefono' => '2494015745'])
            ->assertStatus(409)->assertJsonPath('programado.origen', 'boton');

        $this->assertSame(1, Seguimiento::count());
        $this->getJson(route('seguimientos.presupuesto.contexto', $p))->assertJsonPath('programado.estado', 'programado');
    }

    public function test_presupuesto_que_no_califica_devuelve_422(): void
    {
        $convertido = $this->presupuestoPendiente(['venta_id' => Venta::factory()->create()->id]);
        $rechazado = $this->presupuestoPendiente(['estado' => 'rechazado']);

        $this->postJson($this->url($convertido), ['cuando' => '7d', 'telefono' => '2494015745'])->assertStatus(422);
        $this->postJson($this->url($rechazado), ['cuando' => '7d', 'telefono' => '2494015745'])->assertStatus(422);
        $this->getJson(route('seguimientos.presupuesto.contexto', $convertido))->assertJsonPath('puede_programar', false);
    }

    public function test_telefono_sin_codigo_de_area_rechazado(): void
    {
        $this->postJson($this->url($this->presupuestoPendiente()), ['cuando' => '7d', 'telefono' => '401-5745'])->assertStatus(422);
    }

    public function test_permisos(): void
    {
        $p = $this->presupuestoPendiente();

        $this->actingAs($this->usuarioCon(['presupuestos.ver']));
        $this->postJson($this->url($p), ['cuando' => '7d', 'telefono' => '2494015745'])->assertForbidden();

        $this->actingAs($this->usuarioCon(['seguimientos.gestionar']));
        $this->postJson($this->url($p), ['cuando' => '7d', 'telefono' => '2494015745'])->assertForbidden();

        $this->actingAs($this->usuarioCon(['seguimientos.gestionar', 'presupuestos.ver']));
        $this->postJson($this->url($p), ['cuando' => '7d', 'telefono' => '2494015745'])->assertOk();
    }

    public function test_funcion_inactiva_404(): void
    {
        $this->activarFuncion(false);
        $this->getJson(route('seguimientos.presupuesto.contexto', $this->presupuestoPendiente()))->assertNotFound();
    }

    /** Observer: la cancelación se ve al instante, sin esperar al comando. */
    public function test_convertir_rechazar_aceptar_o_eliminar_cancelan_el_programado(): void
    {
        $casos = [
            MotivoSeguimiento::PresupuestoConvertido->value => fn ($p) => $p->update(['venta_id' => Venta::factory()->create()->id]),
            MotivoSeguimiento::PresupuestoRechazado->value => fn ($p) => $p->update(['estado' => 'rechazado']),
            MotivoSeguimiento::PresupuestoAceptado->value => fn ($p) => $p->update(['estado' => 'aceptado']),
        ];
        foreach ($casos as $motivo => $accion) {
            $p = $this->presupuestoPendiente();
            $s = $this->programarPresupuesto($p, now()->addDay());
            $accion($p);
            $s->refresh();
            $this->assertSame(EstadoSeguimiento::Cancelado, $s->estado, $motivo);
            $this->assertSame($motivo, $s->motivo->value);
            $this->assertNull($s->clave_programado);
        }

        $p = $this->presupuestoPendiente();
        $s = $this->programarPresupuesto($p, now()->addDay());
        $p->delete();
        $s->refresh();
        $this->assertSame(EstadoSeguimiento::Cancelado, $s->estado);
        $this->assertSame(MotivoSeguimiento::PresupuestoEliminado, $s->motivo);
    }

    public function test_cancelar_y_reprogramar_desde_la_pantalla(): void
    {
        $s = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());

        $this->postJson(route('seguimientos.reprogramar', $s), ['fecha_hora' => '2026-12-22T09:15'])->assertOk();
        $this->assertSame('2026-12-22 12:15:00', $s->refresh()->programado_para->format('Y-m-d H:i:s'));

        $this->postJson(route('seguimientos.cancelar', $s))->assertOk();
        $this->assertSame(EstadoSeguimiento::Cancelado, $s->refresh()->estado);
        $this->assertSame(MotivoSeguimiento::CanceladoUsuario, $s->motivo);

        $this->postJson(route('seguimientos.cancelar', $s))->assertStatus(422);
        $this->postJson(route('seguimientos.reprogramar', $s), ['fecha_hora' => '2026-12-22T09:15'])->assertStatus(422);
    }
}
