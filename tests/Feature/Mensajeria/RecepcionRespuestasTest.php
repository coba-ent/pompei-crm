<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Spec 124, US1 (FR-001b, FR-003, FR-004): la recepción registra las respuestas dadas fuera del CRM
 * y el estado refleja quién habló último.
 */
class RecepcionRespuestasTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    protected bool $autenticado = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria(admin: false);
    }

    private function pregunta(array $extra = []): array
    {
        return $extra + [
            'id' => 123456789, 'item_id' => 'MLA111', 'from' => ['id' => 987],
            'text' => '¿Tenés stock?', 'status' => 'UNANSWERED', 'date_created' => '2026-12-14T10:00:00.000Z',
        ];
    }

    public function test_pregunta_nueva_queda_pendiente_con_el_apodo_del_comprador(): void
    {
        Http::fake([
            'api.mercadolibre.com/questions/123456789' => Http::response($this->pregunta()),
            'api.mercadolibre.com/users/987' => Http::response(['id' => 987, 'nickname' => 'JUANPEREZ']),
        ]);

        $this->notificar('questions', '/questions/123456789')->assertOk();

        $conversacion = MercadoLibreConversacion::firstOrFail();
        $this->assertSame('pendiente', $conversacion->estado);
        $this->assertSame('JUANPEREZ', $conversacion->comprador_nickname);
    }

    public function test_pregunta_contestada_desde_ml_registra_la_respuesta_una_vez_y_pasa_a_respondida(): void
    {
        Http::fakeSequence('api.mercadolibre.com/questions/123456789')
            ->push($this->pregunta())
            ->push($this->pregunta(['status' => 'ANSWERED', 'answer' => [
                'text' => 'Sí, tenemos stock.', 'status' => 'ACTIVE', 'date_created' => '2026-12-14T10:00:04.000Z',
            ]]))
            ->push($this->pregunta(['status' => 'ANSWERED', 'answer' => [
                'text' => 'Sí, tenemos stock.', 'status' => 'ACTIVE', 'date_created' => '2026-12-14T10:00:04.000Z',
            ]]));
        Http::fake(['api.mercadolibre.com/users/*' => Http::response(['nickname' => 'JUANPEREZ'])]);

        $this->notificar('questions', '/questions/123456789')->assertOk();
        $this->notificar('questions', '/questions/123456789')->assertOk();
        $this->notificar('questions', '/questions/123456789')->assertOk();

        $this->assertDatabaseCount('ml_mensajes', 2);
        $this->assertDatabaseHas('ml_mensajes', ['ml_id' => '123456789-r', 'origen' => 'negocio', 'texto' => 'Sí, tenemos stock.']);
        $this->assertSame('respondida', MercadoLibreConversacion::firstOrFail()->estado);
    }

    public function test_pregunta_borrada_sin_respuesta_queda_cerrada(): void
    {
        Http::fake([
            'api.mercadolibre.com/questions/123456789' => Http::response($this->pregunta(['status' => 'DELETED'])),
            'api.mercadolibre.com/users/*' => Http::response([], 404),
        ]);

        $this->notificar('questions', '/questions/123456789')->assertOk();

        $conversacion = MercadoLibreConversacion::firstOrFail();
        $this->assertSame('cerrada', $conversacion->estado);
        $this->assertNull($conversacion->comprador_nickname);
    }

    public function test_mensaje_del_vendedor_desde_ml_deja_la_conversacion_respondida(): void
    {
        $this->crearOrden(['comprador_nombre' => 'Juan Pérez', 'comprador_apodo' => 'JUANPEREZ']);

        $mensaje = fn (string $id, int $from, int $to, string $fecha) => [
            'id' => $id, 'from' => ['user_id' => $from], 'to' => ['user_id' => $to], 'text' => 'Texto '.$id,
            'message_date' => ['created' => $fecha],
            'message_resources' => [['id' => '555000111', 'name' => 'packs']],
        ];

        Http::fake([
            'api.mercadolibre.com/messages/m1*' => Http::response(['messages' => [$mensaje('m1', 987, 1, '2026-12-14T10:00:00Z')]]),
            'api.mercadolibre.com/messages/m2*' => Http::response(['messages' => [$mensaje('m2', 1, 987, '2026-12-14T10:05:00Z')]]),
        ]);

        $this->notificar('messages', 'm1')->assertOk();
        $this->assertSame('pendiente', MercadoLibreConversacion::firstOrFail()->estado);

        $this->notificar('messages', 'm2')->assertOk();
        $conversacion = MercadoLibreConversacion::firstOrFail();
        $this->assertSame('respondida', $conversacion->estado);
        $this->assertSame('Juan Pérez (JUANPEREZ)', $conversacion->comprador_nickname);
        $this->assertSame('negocio', MercadoLibreMensaje::where('ml_id', 'm2')->value('origen'));
    }

    public function test_pack_de_carrito_se_vincula_por_ml_pack_id_y_marca_adjuntos(): void
    {
        $orden = $this->crearOrden(['ml_order_id' => '2000001', 'ml_pack_id' => '3000009']);

        Http::fake([
            'api.mercadolibre.com/messages/m1*' => Http::response(['messages' => [[
                'id' => 'm1', 'from' => ['user_id' => 3037674934], 'to' => ['user_id' => 1], 'text' => 'Mirá la foto',
                'message_date' => ['created' => '2026-12-14T10:00:00Z'],
                'message_attachments' => [['filename' => 'foto.jpg']],
                'message_resources' => [['id' => '3000009', 'name' => 'packs']],
            ]]]),
        ]);

        $this->notificar('messages', 'm1')->assertOk();

        $conversacion = MercadoLibreConversacion::firstOrFail();
        $this->assertSame($orden->id, $conversacion->ml_orden_id);
        // Con la mensajería mediada por el agente de ML, el comprador sale de la orden, no del `from`.
        $this->assertSame('987', $conversacion->comprador_ml_id);
        $this->assertStringEndsWith('[Adjunto: ver en Mercado Libre]', MercadoLibreMensaje::firstOrFail()->texto);
    }

    public function test_topics_ajenos_no_se_procesan_ni_auditan(): void
    {
        Http::fake();

        $this->notificar('orders_v2', '/orders/1')->assertOk();

        Http::assertNothingSent();
        $this->assertDatabaseCount('ml_conversaciones', 0);
        $this->assertDatabaseMissing('ml_operaciones_log', ['operacion' => 'webhook_recibido']);
    }
}
