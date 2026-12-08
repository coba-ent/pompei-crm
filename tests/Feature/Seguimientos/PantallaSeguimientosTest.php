<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 — US4: pantalla Seguimientos y sus acciones. */
class PantallaSeguimientosTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
    }

    public function test_index_y_data_con_filtros_y_kpis(): void
    {
        Http::fake();
        $this->get(route('seguimientos.index'))->assertOk()->assertSee('Seguimientos');

        $a = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());
        $b = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());
        $this->postJson(route('seguimientos.cancelar', $b))->assertOk();

        $r = $this->postJson(route('seguimientos.data'), ['draw' => 1, 'start' => 0, 'length' => 10, 'estado' => ['programado']])->assertOk();
        $this->assertSame(1, $r->json('recordsFiltered'));
        $this->assertSame($a->id, $r->json('data.0.fila.id'));
        $this->assertSame('Programado', $r->json('data.0.fila.estado_etiqueta'));

        $this->getJson(route('seguimientos.kpis'))->assertOk()->assertJsonPath('programado', 1)->assertJsonPath('cancelado', 1);
    }

    public function test_enviar_ahora_ignora_ventana_y_tope_pero_no_la_vigencia(): void
    {
        $this->fakeMeta();
        Carbon::setTestNow(Carbon::parse('2026-12-09 22:00', 'America/Argentina/Buenos_Aires'));
        SeguimientoConfiguracion::actual()->update(['tope_diario' => 1]);
        $s = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());

        $this->postJson(route('seguimientos.enviarAhora', $s))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(EstadoSeguimiento::Enviado, $s->refresh()->estado);
        $this->assertFalse($s->envio_automatico);

        $p = $this->presupuestoPendiente(['estado' => 'pendiente']);
        $c = $this->programarPresupuesto($p, now()->addDay());
        Seguimiento::withoutEvents(fn () => $p->newQuery()->whereKey($p->id)->update(['estado' => 'rechazado']));
        $this->postJson(route('seguimientos.enviarAhora', $c))->assertOk()->assertJsonPath('resultado', 'cancelado');
        $this->assertSame(1, $this->mensajesEnviados());
    }

    public function test_reintentar_crea_uno_nuevo_vinculado(): void
    {
        $this->fakeMeta();
        $cliente = $this->cliente(['telefono_celular' => null]);
        $s = $this->programarPresupuesto($this->presupuestoPendiente([], $cliente));
        $this->artisan('seguimientos:procesar');
        $this->assertSame(EstadoSeguimiento::Omitido, $s->refresh()->estado);

        $r = $this->postJson(route('seguimientos.reintentar', $s), ['telefono' => '249 401-5745'])->assertOk();

        $nuevo = Seguimiento::findOrFail($r->json('seguimiento.id'));
        $this->assertSame($s->id, $nuevo->reintento_de_id);
        $this->assertSame('+5492494015745', $nuevo->telefono);
        $this->assertSame(EstadoSeguimiento::Omitido, $s->refresh()->estado);

        $this->postJson(route('seguimientos.reintentar', $nuevo))->assertStatus(422);
    }

    public function test_no_enviar_marca_cancela_y_desmarca(): void
    {
        Http::fake();
        $s = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());

        $this->postJson(route('seguimientos.clientes.noEnviar', $s->cliente_id), ['valor' => 1])->assertOk();
        $this->assertTrue($s->cliente->refresh()->no_enviar_seguimientos);
        $this->assertSame(MotivoSeguimiento::ClienteNoAcepta, $s->refresh()->motivo);

        $this->postJson(route('seguimientos.presupuesto.programar', $this->presupuestoPendiente([], $s->cliente)), ['cuando' => '7d', 'telefono' => '2494015745'])->assertStatus(422);

        $this->postJson(route('seguimientos.clientes.noEnviar', $s->cliente_id), ['valor' => 0])->assertOk();
        $this->assertFalse($s->cliente->refresh()->no_enviar_seguimientos);
    }

    public function test_permisos_ver_y_gestionar(): void
    {
        Http::fake();
        $s = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDay());

        $this->actingAs($this->usuarioCon(['seguimientos.ver']));
        $this->get(route('seguimientos.index'))->assertOk();
        $this->postJson(route('seguimientos.cancelar', $s))->assertForbidden();

        $this->actingAs($this->usuarioCon([]));
        $this->get(route('seguimientos.index'))->assertForbidden();

        $this->activarFuncion(false);
        $this->actingAs($this->usuarioCon(['seguimientos.ver']));
        $this->get(route('seguimientos.index'))->assertNotFound();
    }
}
