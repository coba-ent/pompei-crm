<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Enums\Whatsapp\EstadoMensaje;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Permiso;
use App\Models\Presupuesto;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 117 — US4 (historial) y US5 (mensaje de prueba, caída y alerta de Monitoreo). */
class HistorialYPruebaTest extends TestCase
{
    use ConWhatsapp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hacerAdmin();
        $this->activarFuncion();
        $this->configurar();
    }

    private function datatables(array $extra = []): array
    {
        return $extra + [
            'draw' => 1, 'start' => 0, 'length' => 25,
            'order' => [['column' => 0, 'dir' => 'desc']],
            'search' => ['value' => '', 'regex' => 'false'],
            'columns' => [
                ['data' => 'created_at', 'name' => 'created_at', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'documento', 'name' => 'documento', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ['data' => 'telefono', 'name' => 'telefono', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ],
        ];
    }

    public function test_historial_lista_solo_salientes_con_filtros_y_link(): void
    {
        $p = Presupuesto::factory()->create();
        WhatsappMensaje::create(['direccion' => 'saliente', 'wamid' => 'w1', 'telefono' => '+5491155556666', 'tipo' => 'template', 'estado' => EstadoMensaje::Leido, 'origen_tipo' => 'presupuesto', 'origen_id' => $p->id, 'origen_etiqueta' => 'Presupuesto '.$p->id]);
        WhatsappMensaje::create(['direccion' => 'saliente', 'wamid' => 'w2', 'telefono' => '+5491155550000', 'tipo' => 'template', 'estado' => EstadoMensaje::Fallido, 'origen_tipo' => 'venta', 'origen_id' => 999, 'origen_etiqueta' => 'Venta 0001-00000099', 'error_mensaje' => 'No tiene WhatsApp']);
        WhatsappMensaje::create(['direccion' => 'entrante', 'wamid' => 'w3', 'telefono' => '+5491155556666', 'tipo' => 'text', 'estado' => EstadoMensaje::Recibido, 'cuerpo' => 'hola']);

        $todos = $this->postJson(route('configuracion.whatsapp.historial.data'), $this->datatables())->assertOk();
        $this->assertSame(2, $todos->json('recordsTotal'));
        $this->assertStringNotContainsString('hola', $todos->getContent());
        $filas = collect($todos->json('data'))->keyBy('wamid');
        $this->assertStringContainsString(route('presupuestos.show', $p), $filas['w1']['documento']);
        $this->assertStringContainsString('(eliminado)', $filas['w2']['documento']);

        $fallidos = $this->postJson(route('configuracion.whatsapp.historial.data'), $this->datatables(['estado' => 'fallido']))->assertOk();
        $this->assertSame(1, $fallidos->json('recordsFiltered'));

        $manana = $this->postJson(route('configuracion.whatsapp.historial.data'), $this->datatables(['desde' => now()->addDay()->toDateString()]))->assertOk();
        $this->assertSame(0, $manana->json('recordsFiltered'));
    }

    public function test_mensaje_de_prueba_con_documento_sube_el_ejemplo(): void
    {
        $plantilla = $this->plantilla();
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIAEJ']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.PRUEBA']]]),
        ]);

        $this->postJson(route('configuracion.whatsapp.mensajePrueba'), ['telefono' => '+5491155556666', 'plantilla_id' => $plantilla->id])
            ->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn (PeticionHttp $r) => str_ends_with($r->url(), '/messages')
            && $r['template']['components'][0]['parameters'][0]['document'] === ['id' => 'MEDIAEJ', 'filename' => 'Ejemplo.pdf']
            && $r['template']['components'][1]['parameters'][0]['text'] === 'Prueba');

        $m = WhatsappMensaje::sole();
        $this->assertTrue($m->es_prueba);
        $this->assertSame('prueba', $m->origen_tipo);
    }

    public function test_mensaje_de_prueba_sin_variables_manda_el_payload_minimo(): void
    {
        $plantilla = $this->plantilla(['nombre' => 'hello_world', 'idioma' => 'en_US', 'tipo_encabezado' => 'TEXT', 'cuerpo' => 'Hello World', 'variables' => []]);
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.HW']]])]);

        $this->postJson(route('configuracion.whatsapp.mensajePrueba'), ['telefono' => '+5491155556666', 'plantilla_id' => $plantilla->id])->assertOk();

        Http::assertSent(fn (PeticionHttp $r) => $r['template'] === ['name' => 'hello_world', 'language' => ['code' => 'en_US']]);
    }

    public function test_mensaje_de_prueba_con_plantilla_no_aprobada(): void
    {
        $plantilla = $this->plantilla(['estado' => 'PENDING']);
        $this->postJson(route('configuracion.whatsapp.mensajePrueba'), ['telefono' => '+5491155556666', 'plantilla_id' => $plantilla->id])->assertStatus(422);
    }

    public function test_un_token_revocado_al_enviar_deja_la_integracion_caida_y_avisa_en_monitoreo(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = Presupuesto::factory()->create(['cliente_id' => Cliente::factory()->create()->id]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token', 'code' => 190]], 401)]);

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertOk()->assertJsonPath('ok', false);
        $this->assertSame(EstadoConexionWhatsapp::Caida, WhatsappConfiguracion::instancia()->estado);

        $rol = Rol::create(['nombre' => 'Con monitoreo', 'es_sistema' => false]);
        $rol->permisos()->attach(Permiso::create(['codigo' => 'monitoreo.ver', 'descripcion' => 'x', 'modulo' => 'monitoreo'])->id);
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $resumen = $this->actingAs($usuario)->getJson(route('monitoreo.resumen'))->assertOk();
        $this->assertContains('whatsapp:caida', collect($resumen->json('notificaciones.items'))->pluck('clave')->all());
        $this->assertSame(1, $resumen->json('notificaciones.porTipo.whatsapp'));

        // Al volver a conectar, la alerta desaparece.
        WhatsappConfiguracion::instancia()->forceFill(['estado' => EstadoConexionWhatsapp::Conectada])->save();
        $resumen = $this->getJson(route('monitoreo.resumen'))->assertOk();
        $this->assertNotContains('whatsapp:caida', collect($resumen->json('notificaciones.items'))->pluck('clave')->all());
    }
}
