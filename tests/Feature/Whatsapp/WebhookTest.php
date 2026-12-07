<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoMensaje;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 117 — US4: webhook de Meta (verificación, firma, estados, entrantes, plantillas). */
class WebhookTest extends TestCase
{
    use ConWhatsapp;
    use RefreshDatabase;

    protected bool $autenticado = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activarFuncion();
        $this->configurar();
    }

    private function saliente(string $wamid = 'wamid.OUT1', array $extra = []): WhatsappMensaje
    {
        return WhatsappMensaje::create($extra + [
            'direccion' => 'saliente', 'wamid' => $wamid, 'telefono' => '+5491155556666',
            'tipo' => 'template', 'estado' => EstadoMensaje::Aceptado,
        ]);
    }

    private function evento(string $wamid, string $status, int $ts, array $extra = []): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '5556667778', 'changes' => [[
            'field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'statuses' => [$extra + [
                'id' => $wamid, 'status' => $status, 'timestamp' => (string) $ts, 'recipient_id' => '5491155556666',
            ]]],
        ]]]]];
    }

    private function entrante(array $mensaje, array $contacto = ['profile' => ['name' => 'Juan'], 'wa_id' => '5491155556666']): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '5556667778', 'changes' => [[
            'field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'contacts' => [$contacto], 'messages' => [$mensaje + [
                'from' => '5491155556666', 'timestamp' => '1765000000',
            ]]],
        ]]]]];
    }

    public function test_verificacion_con_token_correcto_devuelve_el_challenge(): void
    {
        $token = WhatsappConfiguracion::instancia()->verify_token;

        $r = $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token='.$token.'&hub.challenge=12345');
        $r->assertOk();
        $this->assertSame('12345', $r->getContent());
        $this->assertStringStartsWith('text/plain', $r->headers->get('Content-Type'));

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=12345')->assertForbidden();
    }

    public function test_firma_invalida_o_ausente_se_rechaza_sin_procesar(): void
    {
        $m = $this->saliente();
        $payload = $this->evento('wamid.OUT1', 'delivered', 1765000000);

        $this->webhook($payload, 'sha256=deadbeef')->assertForbidden();
        $this->webhook($payload, $this->firmar(json_encode($payload), 'otro-secreto'))->assertForbidden();
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload))->assertForbidden();

        $this->assertSame(EstadoMensaje::Aceptado, $m->fresh()->estado);
        $this->assertNull(WhatsappConfiguracion::instancia()->ultimo_webhook_en);
    }

    public function test_sin_app_secret_configurado_se_rechaza(): void
    {
        WhatsappConfiguracion::instancia()->forceFill(['app_secret' => null])->save();
        $this->webhook($this->evento('x', 'sent', 1))->assertForbidden();
    }

    public function test_estados_avanzan_y_no_retroceden(): void
    {
        $m = $this->saliente();

        $this->webhook($this->evento('wamid.OUT1', 'sent', 1765000000, ['pricing' => ['billable' => true, 'category' => 'utility', 'pricing_model' => 'PMP']]))->assertOk();
        $this->webhook($this->evento('wamid.OUT1', 'read', 1765000200))->assertOk();
        $this->webhook($this->evento('wamid.OUT1', 'delivered', 1765000100))->assertOk(); // llega tarde
        $this->webhook($this->evento('wamid.OUT1', 'read', 1765000200))->assertOk();      // duplicado

        $m->refresh();
        $this->assertSame(EstadoMensaje::Leido, $m->estado);
        $this->assertNotNull($m->enviado_en);
        $this->assertNotNull($m->entregado_en);
        $this->assertSame(1765000200, $m->leido_en->timestamp);
        $this->assertSame('utility', $m->categoria_facturacion);
        $this->assertTrue($m->facturable);
        $this->assertNotNull(WhatsappConfiguracion::instancia()->ultimo_webhook_en);
    }

    public function test_failed_guarda_el_motivo_traducido_pero_no_pisa_una_entrega(): void
    {
        $a = $this->saliente('wamid.A');
        $b = $this->saliente('wamid.B');
        $error = ['errors' => [['code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'x']]]];

        $this->webhook($this->evento('wamid.A', 'failed', 1765000000, $error))->assertOk();
        $this->webhook($this->evento('wamid.B', 'delivered', 1765000000))->assertOk();
        $this->webhook($this->evento('wamid.B', 'failed', 1765000100, $error))->assertOk();

        $a->refresh();
        $this->assertSame(EstadoMensaje::Fallido, $a->estado);
        $this->assertSame('131026', $a->error_codigo);
        $this->assertStringContainsString('no tiene WhatsApp', $a->error_mensaje);
        $this->assertSame(EstadoMensaje::Entregado, $b->fresh()->estado);
    }

    public function test_estado_de_un_mensaje_ajeno_se_ignora(): void
    {
        $this->webhook($this->evento('wamid.DESCONOCIDO', 'delivered', 1))->assertOk();
        $this->assertSame(0, WhatsappMensaje::count());
    }

    public function test_mensaje_entrante_se_guarda_con_el_cliente_y_sin_duplicar(): void
    {
        $cliente = Cliente::factory()->create(['telefono_celular' => '011 15 5555-6666']);
        $payload = $this->entrante(['id' => 'wamid.IN1', 'type' => 'text', 'text' => ['body' => 'Gracias!']]);

        $this->webhook($payload)->assertOk();
        $this->webhook($payload)->assertOk();

        $m = WhatsappMensaje::sole();
        $this->assertSame('entrante', $m->direccion);
        $this->assertSame(EstadoMensaje::Recibido, $m->estado);
        $this->assertSame('+5491155556666', $m->telefono);
        $this->assertSame('Gracias!', $m->cuerpo);
        $this->assertSame('Juan', $m->nombre_perfil);
        $this->assertSame($cliente->id, $m->cliente_id);
        $this->assertSame(1765000000, $m->meta_timestamp->timestamp);
    }

    public function test_reconoce_al_cliente_por_el_telefono_escrito_en_el_nombre(): void
    {
        $cliente = Cliente::factory()->create(['nombre' => 'solange 11 5555-6666', 'telefono_celular' => null, 'telefono' => null]);

        $this->webhook($this->entrante(['id' => 'wamid.IN5', 'type' => 'text', 'text' => ['body' => 'hola']]))->assertOk();

        $this->assertSame($cliente->id, WhatsappMensaje::sole()->cliente_id);
    }

    public function test_dos_clientes_con_el_mismo_numero_no_se_asocia_ninguno(): void
    {
        Cliente::factory()->create(['telefono_celular' => '11 5555 6666']);
        Cliente::factory()->create(['telefono' => '+54 9 11 5555-6666']);

        $this->webhook($this->entrante(['id' => 'wamid.IN2', 'type' => 'text', 'text' => ['body' => 'hola']]))->assertOk();

        $this->assertNull(WhatsappMensaje::sole()->cliente_id);
    }

    public function test_una_respuesta_hereda_el_cliente_del_mensaje_original(): void
    {
        $cliente = Cliente::factory()->create(['telefono_celular' => null, 'telefono' => null]);
        $this->saliente('wamid.ORIG', ['cliente_id' => $cliente->id]);

        $this->webhook($this->entrante(['id' => 'wamid.IN3', 'type' => 'text', 'text' => ['body' => 'ok'], 'context' => ['id' => 'wamid.ORIG']]))->assertOk();

        $m = WhatsappMensaje::where('wamid', 'wamid.IN3')->sole();
        $this->assertSame($cliente->id, $m->cliente_id);
        $this->assertSame('wamid.ORIG', $m->responde_a_wamid);
    }

    public function test_entrante_con_archivo_guarda_la_referencia_sin_descargarlo(): void
    {
        Http::fake();

        $this->webhook($this->entrante(['id' => 'wamid.IN4', 'type' => 'document', 'document' => [
            'id' => 'MEDIA999', 'mime_type' => 'application/pdf', 'filename' => 'comprobante.pdf', 'caption' => 'te mando el pago',
        ]]))->assertOk();

        $m = WhatsappMensaje::sole();
        $this->assertSame('MEDIA999', $m->media_id);
        $this->assertSame('application/pdf', $m->media_mime);
        $this->assertSame('comprobante.pdf', $m->archivo_nombre);
        $this->assertSame('te mando el pago', $m->cuerpo);
        Http::assertNothingSent();
    }

    public function test_eventos_de_plantillas_actualizan_estado_y_categoria(): void
    {
        $plantilla = $this->plantilla(['meta_id' => '777']);
        WhatsappUsoPlantilla::create(['uso' => 'envio_venta', 'plantilla_id' => $plantilla->id, 'mapa_variables' => UsoPlantilla::EnvioVenta->mapaSugerido()]);

        $this->webhook(['entry' => [['changes' => [
            ['field' => 'message_template_status_update', 'value' => ['event' => 'PAUSED', 'message_template_id' => 777, 'reason' => 'NONE']],
            ['field' => 'template_category_update', 'value' => ['message_template_id' => 777, 'new_category' => 'MARKETING', 'previous_category' => 'UTILITY']],
        ]]]])->assertOk();

        $plantilla->refresh();
        $this->assertSame('PAUSED', $plantilla->estado);
        $this->assertSame('MARKETING', $plantilla->categoria);
        $this->assertNotNull(WhatsappUsoPlantilla::para(UsoPlantilla::EnvioVenta)->motivoNoListo());
    }

    public function test_campo_desconocido_y_funcion_inactiva_igual_responden_200(): void
    {
        $this->activarFuncion(false);
        $m = $this->saliente();

        $this->webhook(['entry' => [['changes' => [['field' => 'account_update', 'value' => ['x' => 1]]]]]])->assertOk();
        $this->webhook($this->evento('wamid.OUT1', 'delivered', 1765000000))->assertOk();

        $this->assertSame(EstadoMensaje::Entregado, $m->fresh()->estado);
    }
}
