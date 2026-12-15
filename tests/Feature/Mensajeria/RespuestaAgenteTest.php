<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 124, FR-016 (R8): respuesta en conversaciones mediadas por el agente de ML. */
class RespuestaAgenteTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    private MercadoLibreConversacion $conversacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();

        $this->conversacion = MercadoLibreConversacion::create([
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => '3000009', 'estado' => 'pendiente',
        ]);
        MercadoLibreMensaje::create([
            'ml_conversacion_id' => $this->conversacion->id, 'ml_id' => 'pm1', 'origen' => 'comprador',
            'texto' => '¿Cuándo llega?', 'enviado_en' => now(),
        ]);
    }

    public function test_conversacion_mediada_usa_la_ruta_del_agente(): void
    {
        Http::fake(function (Request $r) {
            if ($r->method() === 'GET') {
                return Http::response(['conversation_status' => ['path' => '/packs/3000009/sellers/1/conversations/post_sale_agent']]);
            }

            return Http::response(['id' => 'resp-1'], 201);
        });

        $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => 'Llega mañana.'])->assertOk();

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_contains($r->url(), 'mark_as_read=false'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/messages/packs/3000009/sellers/1/conversations/post_sale_agent')
            && $r['to']['user_id'] === '3037674934');
        $this->assertDatabaseHas('ml_mensajes', ['ml_id' => 'resp-1', 'origen' => 'negocio']);
    }

    public function test_conversacion_comun_usa_la_ruta_estandar(): void
    {
        Http::fake(function (Request $r) {
            return $r->method() === 'GET'
                ? Http::response(['conversation_status' => ['path' => '/packs/3000009/sellers/1', 'status' => 'active']])
                : Http::response(['id' => 'resp-2'], 201);
        });

        $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => 'Llega mañana.'])->assertOk();

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && str_contains($r->url(), '/messages/packs/3000009/sellers/1?tag=post_sale')
            && $r['to']['user_id'] === '987');
    }

    public function test_respuesta_a_pregunta_no_se_duplica_cuando_ml_la_renotifica(): void
    {
        $pregunta = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA111', 'estado' => 'pendiente',
        ]);
        MercadoLibreMensaje::create([
            'ml_conversacion_id' => $pregunta->id, 'ml_id' => '555', 'origen' => 'comprador', 'texto' => '¿Stock?', 'enviado_en' => now(),
        ]);

        Http::fake([
            'api.mercadolibre.com/answers' => Http::response(['id' => 555], 200),
            'api.mercadolibre.com/questions/555' => Http::response([
                'id' => 555, 'item_id' => 'MLA111', 'from' => ['id' => 987], 'text' => '¿Stock?', 'status' => 'ANSWERED',
                'date_created' => now()->toIso8601String(),
                'answer' => ['text' => 'Sí.', 'status' => 'ACTIVE', 'date_created' => now()->toIso8601String()],
            ]),
            'api.mercadolibre.com/users/*' => Http::response(['nickname' => 'X']),
        ]);

        $this->postJson("/mensajeria/{$pregunta->id}/responder", ['texto' => 'Sí.'])->assertOk();
        $this->notificar('questions', '/questions/555')->assertOk();

        $this->assertSame(1, MercadoLibreMensaje::where('ml_conversacion_id', $pregunta->id)->where('origen', 'negocio')->count());
        $this->assertSame('respondida', $pregunta->fresh()->estado);
    }
}
