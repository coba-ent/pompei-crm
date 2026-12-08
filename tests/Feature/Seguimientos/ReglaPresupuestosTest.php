<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 — US2: regla "a los N días, si sigue pendiente y sin venta", sólo hacia adelante. */
class ReglaPresupuestosTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
        Http::fake();
    }

    private function activar(int $dias = 3, ?float $minimo = null): void
    {
        $this->putJson(route('seguimientos.configuracion.guardar'), [
            'regla_activa' => 1, 'regla_dias' => $dias, 'regla_importe_minimo' => $minimo,
            'ventana_desde' => '09:00', 'ventana_hasta' => '20:00', 'ventana_dias' => [1, 2, 3, 4, 5, 6], 'tope_diario' => 100,
        ])->assertOk();
    }

    private function desactivar(): void
    {
        $this->putJson(route('seguimientos.configuracion.guardar'), [
            'regla_activa' => 0, 'regla_dias' => 3,
            'ventana_desde' => '09:00', 'ventana_hasta' => '20:00', 'ventana_dias' => [1, 2, 3, 4, 5, 6], 'tope_diario' => 100,
        ])->assertOk();
    }

    public function test_solo_presupuestos_creados_despues_de_activarla(): void
    {
        $viejo = $this->presupuestoPendiente(['fecha_emision' => '2026-12-09']);
        Carbon::setTestNow(now()->addMinute());
        $this->activar(3);
        Carbon::setTestNow(now()->addMinute());
        $nuevo = $this->presupuestoPendiente(['fecha_emision' => '2026-12-09']);

        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true])->assertSuccessful();

        $this->assertSame(0, Seguimiento::where('presupuesto_id', $viejo->id)->count());
        $s = Seguimiento::where('presupuesto_id', $nuevo->id)->sole();
        $this->assertSame(OrigenSeguimiento::Regla, $s->origen);
        $this->assertSame('2026-12-12 13:00:00', $s->programado_para->format('Y-m-d H:i:s')); // 12/12 10:00 AR
        $this->assertNull($s->telefono);
    }

    public function test_importe_minimo(): void
    {
        $this->activar(3, 1000000);
        Carbon::setTestNow(now()->addMinute());
        $grande = $this->presupuestoPendiente(['total' => 2000000]);
        $chico = $this->presupuestoPendiente(['total' => 500000]);

        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true]);

        $this->assertSame(1, Seguimiento::where('presupuesto_id', $grande->id)->count());
        $this->assertSame(0, Seguimiento::where('presupuesto_id', $chico->id)->count());
    }

    public function test_emision_vieja_sale_en_la_proxima_apertura(): void
    {
        $this->activar(3);
        Carbon::setTestNow(now()->addMinute());
        $p = $this->presupuestoPendiente(['fecha_emision' => '2026-11-01']);

        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true]);

        $this->assertTrue(Seguimiento::where('presupuesto_id', $p->id)->sole()->programado_para->lessThanOrEqualTo(now()));
    }

    public function test_no_duplica_el_del_boton_ni_recrea_uno_cancelado(): void
    {
        $this->activar(3);
        Carbon::setTestNow(now()->addMinute());
        $conBoton = $this->presupuestoPendiente();
        $this->programarPresupuesto($conBoton, now()->addDays(10));
        $p = $this->presupuestoPendiente();

        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true]);
        $this->assertSame(1, Seguimiento::where('presupuesto_id', $conBoton->id)->count());

        $s = Seguimiento::where('presupuesto_id', $p->id)->sole();
        $this->postJson(route('seguimientos.cancelar', $s))->assertOk();
        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true]);
        $this->assertSame(1, Seguimiento::where('presupuesto_id', $p->id)->count());
    }

    public function test_desactivar_cancela_solo_los_de_la_regla_y_reactivar_renueva_el_corte(): void
    {
        $this->activar(3);
        Carbon::setTestNow(now()->addMinute());
        $porRegla = $this->presupuestoPendiente();
        $conBoton = $this->programarPresupuesto($this->presupuestoPendiente(), now()->addDays(10));
        $this->artisan('seguimientos:procesar', ['--sin-enviar' => true]);
        $regla = Seguimiento::where('presupuesto_id', $porRegla->id)->sole();

        $this->desactivar();

        $this->assertSame(EstadoSeguimiento::Cancelado, $regla->refresh()->estado);
        $this->assertSame(MotivoSeguimiento::ReglaDesactivada, $regla->motivo);
        $this->assertSame(EstadoSeguimiento::Programado, $conBoton->refresh()->estado);

        $antes = SeguimientoConfiguracion::actual()->regla_activada_en;
        Carbon::setTestNow(now()->addHour());
        $this->activar(3);
        $this->assertTrue(SeguimientoConfiguracion::actual()->regla_activada_en->greaterThan($antes));
    }

    public function test_configuracion_solo_admin_y_validaciones(): void
    {
        $this->putJson(route('seguimientos.configuracion.guardar'), [
            'regla_activa' => 1, 'regla_dias' => 0, 'ventana_desde' => '20:00', 'ventana_hasta' => '09:00', 'ventana_dias' => [], 'tope_diario' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['regla_dias', 'ventana_hasta', 'ventana_dias', 'tope_diario']);

        $this->getJson(route('seguimientos.configuracion.mostrar'))->assertOk()
            ->assertJsonPath('ventana_desde', '09:00')
            ->assertJsonPath('usos.0.uso', 'seguimiento_presupuesto')
            ->assertJsonPath('usos.0.listo', true);

        $this->actingAs($this->usuarioCon(['seguimientos.ver', 'seguimientos.gestionar']));
        $this->getJson(route('seguimientos.configuracion.mostrar'))->assertForbidden();
    }
}
