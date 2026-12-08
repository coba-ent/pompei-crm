<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Seguimientos\Seguimiento;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use App\Services\Seguimientos\EnviadorSeguimientos;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 — el motor: envía lo vencido una sola vez, respeta ventana/tope y nunca reintenta solo. */
class ProcesarSeguimientosTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
    }

    public function test_vencido_se_envia_una_vez_con_el_pdf_y_queda_en_el_presupuesto(): void
    {
        $this->fakeMeta();
        $p = $this->presupuestoPendiente();
        $s = $this->programarPresupuesto($p);

        $this->artisan('seguimientos:procesar')->assertSuccessful();
        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(1, $this->mensajesEnviados());
        Http::assertSent(function (PeticionHttp $r) use ($p) {
            if (! str_ends_with($r->url(), '/messages')) {
                return false;
            }
            $t = $r->data()['template'];
            $this->assertSame('crm_seguimiento_presupuesto', $t['name']);
            $this->assertSame('+5492494015745', $r->data()['to']);
            $this->assertSame('Presupuesto-'.$p->id.'.pdf', $t['components'][0]['parameters'][0]['document']['filename']);
            $this->assertSame(['Juan', (string) $p->id, '7'], array_column($t['components'][1]['parameters'], 'text'));

            return true;
        });

        $s->refresh();
        $this->assertSame(EstadoSeguimiento::Enviado, $s->estado);
        $this->assertNull($s->clave_programado);
        $this->assertTrue($s->envio_automatico);
        $m = WhatsappMensaje::findOrFail($s->wa_mensaje_id);
        $this->assertSame('presupuesto', $m->origen_tipo);
        $this->assertSame($p->id, (int) $m->origen_id);
        $this->assertNull($m->usuario_id);
    }

    public function test_reclamo_atomico_un_enviando_no_se_vuelve_a_enviar(): void
    {
        $this->fakeMeta();
        $s = $this->programarPresupuesto($this->presupuestoPendiente());
        Seguimiento::query()->whereKey($s->id)->update(['estado' => EstadoSeguimiento::Enviando->value, 'reclamado_en' => now()]);

        $r = app(EnviadorSeguimientos::class)->enviar($s, true);

        $this->assertSame('no_programado', $r['resultado']);
        $this->assertSame(0, $this->mensajesEnviados());
    }

    public function test_presupuesto_convertido_se_cancela_al_enviar_sin_llamar_a_meta(): void
    {
        $this->fakeMeta();
        $p = $this->presupuestoPendiente();
        $s = $this->programarPresupuesto($p);
        // Sin pasar por el observer: la verificación al enviar es la red de seguridad.
        Seguimiento::withoutEvents(fn () => $p->newQuery()->whereKey($p->id)->update(['venta_id' => \App\Models\Venta::factory()->create()->id]));

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Cancelado, $s->refresh()->estado);
        $this->assertSame(MotivoSeguimiento::PresupuestoConvertido, $s->motivo);
    }

    public function test_fuera_de_la_ventana_no_sale(): void
    {
        $this->fakeMeta();
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:30', 'America/Argentina/Buenos_Aires'));
        $s = $this->programarPresupuesto($this->presupuestoPendiente());

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Programado, $s->refresh()->estado);
    }

    public function test_tope_diario_corre_el_resto_en_orden(): void
    {
        $this->fakeMeta();
        SeguimientoConfiguracion::actual()->update(['tope_diario' => 2]);
        $a = $this->programarPresupuesto($this->presupuestoPendiente(), now()->subMinutes(3));
        $b = $this->programarPresupuesto($this->presupuestoPendiente(), now()->subMinutes(2));
        $c = $this->programarPresupuesto($this->presupuestoPendiente(), now()->subMinutes(1));

        $this->artisan('seguimientos:procesar')->assertSuccessful();
        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(2, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Enviado, $a->refresh()->estado);
        $this->assertSame(EstadoSeguimiento::Enviado, $b->refresh()->estado);
        $this->assertSame(EstadoSeguimiento::Programado, $c->refresh()->estado);
    }

    public function test_sin_telefono_queda_omitido_sin_llamar_a_meta(): void
    {
        $this->fakeMeta();
        $cliente = $this->cliente(['nombre' => 'CONSUMIDOR FINAL', 'nombre_pila' => null, 'telefono_celular' => null]);
        $s = $this->programarPresupuesto($this->presupuestoPendiente([], $cliente));

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Omitido, $s->refresh()->estado);
        $this->assertSame(MotivoSeguimiento::SinTelefono, $s->motivo);
    }

    public function test_error_de_meta_queda_fallido_y_no_se_reintenta(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => Http::response(['error' => ['message' => 'x', 'code' => 131026]], 400),
        ]);
        $s = $this->programarPresupuesto($this->presupuestoPendiente());

        $this->artisan('seguimientos:procesar')->assertSuccessful();
        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(1, $this->mensajesEnviados());
        $s->refresh();
        $this->assertSame(EstadoSeguimiento::Fallido, $s->estado);
        $this->assertSame(MotivoSeguimiento::ErrorMeta, $s->motivo);
        $this->assertNotNull($s->motivo_detalle);
    }

    public function test_integracion_caida_no_envia_y_queda_programado(): void
    {
        $this->fakeMeta();
        $this->configurar(EstadoConexionWhatsapp::Caida);
        $s = $this->programarPresupuesto($this->presupuestoPendiente());

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Programado, $s->refresh()->estado);
    }

    public function test_sin_plantilla_aprobada_queda_programado_con_aviso(): void
    {
        $this->fakeMeta();
        \App\Models\Integraciones\WhatsappUsoPlantilla::query()->where('uso', 'seguimiento_presupuesto')->delete();
        $s = $this->programarPresupuesto($this->presupuestoPendiente());

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $s->refresh();
        $this->assertSame(EstadoSeguimiento::Programado, $s->estado);
        $this->assertStringContainsString('plantilla', $s->motivo_detalle);
    }

    public function test_enviando_viejo_pasa_a_fallido_interrumpido_sin_reenviar(): void
    {
        $this->fakeMeta();
        $s = $this->programarPresupuesto($this->presupuestoPendiente());
        Seguimiento::query()->whereKey($s->id)->update(['estado' => EstadoSeguimiento::Enviando->value, 'reclamado_en' => now()->subMinutes(15)]);

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $s->refresh();
        $this->assertSame(EstadoSeguimiento::Fallido, $s->estado);
        $this->assertSame(MotivoSeguimiento::Interrumpido, $s->motivo);
        $this->assertNull($s->clave_programado);
    }

    public function test_funcion_inactiva_no_hace_nada(): void
    {
        $this->fakeMeta();
        $this->activarFuncion(false);
        $s = $this->programarPresupuesto($this->presupuestoPendiente());

        $this->artisan('seguimientos:procesar')->assertSuccessful();

        $this->assertSame(0, $this->mensajesEnviados());
        $this->assertSame(EstadoSeguimiento::Programado, $s->refresh()->estado);
    }
}
