<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Mercado Libre bloquea la mensajería de una venta con reclamo abierto o cancelada (caso real del
 * 28/12/2026: el envío volvía con "falta de permisos"). Se avisa y no se intenta enviar.
 */
class ConversacionBloqueadaTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    private MercadoLibreConversacion $conversacion;

    /** Lo que contesta Mercado Libre al leer el pack: un solo fake, porque los fakes se apilan. */
    private array $estadoMl = ['status' => 'active'];

    private int $codigoMl = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();

        $this->conversacion = MercadoLibreConversacion::create([
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => '3000009', 'estado' => 'pendiente',
        ]);
        MercadoLibreMensaje::create([
            'ml_conversacion_id' => $this->conversacion->id, 'ml_id' => 'pm1', 'origen' => 'comprador',
            'texto' => 'Me llegó roto el espejo.', 'enviado_en' => now(),
        ]);

        Http::fake(fn (Request $r) => $r->method() === 'GET'
            ? Http::response(['conversation_status' => ['path' => '/packs/3000009/sellers/1'] + $this->estadoMl], $this->codigoMl)
            : Http::response(['status_code' => 403, 'message' => 'blocked_conversation_send_message_forbidden'], 403));
    }

    private function packBloqueado(string $substatus): void
    {
        $this->estadoMl = ['status' => 'blocked', 'substatus' => $substatus];
    }

    public function test_con_reclamo_no_envia_y_explica_por_que(): void
    {
        $this->packBloqueado('blocked_by_claim');

        $this->postJson("/mensajeria/{$this->conversacion->id}/responder", ['texto' => 'Te lo cambiamos.'])
            ->assertStatus(422)
            ->assertJsonPath('bloqueada', true)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'reclamo abierto'));

        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
        $this->assertSame('blocked_by_claim', $this->conversacion->fresh()->bloqueo_ml);
        $this->assertDatabaseCount('ml_respuestas_enviadas', 0);
    }

    public function test_venta_cancelada_y_motivo_desconocido(): void
    {
        $this->packBloqueado('blocked_by_cancelled_order');
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")
            ->assertOk()->assertJsonPath('bloqueo', fn ($t) => str_contains($t, 'la venta se canceló'));

        $this->conversacion->update(['bloqueo_ml_revisado_en' => null]);
        $this->packBloqueado('blocked_by_algo_nuevo');
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")
            ->assertJsonPath('bloqueo', fn ($t) => str_contains($t, 'Revisala desde Mercado Libre'));
    }

    public function test_al_abrir_se_muestra_y_se_destraba_cuando_ml_lo_libera(): void
    {
        $this->packBloqueado('blocked_by_claim');
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")->assertJsonPath('bloqueo', fn ($t) => $t !== null);
        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertJsonPath('conversacion.bloqueo', fn ($t) => str_contains($t, 'reclamo'));

        // Recién revisada: no se vuelve a preguntar.
        $this->estadoMl = ['status' => 'active'];
        $lecturas = fn () => Http::recorded(fn (Request $r) => $r->method() === 'GET')->count();
        $antes = $lecturas();
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")->assertJsonPath('bloqueo', fn ($t) => $t !== null);
        $this->assertSame($antes, $lecturas());

        // Pasado el rato, ML ya la liberó (reclamo cerrado).
        $this->travel(3)->minutes();
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")->assertJsonPath('bloqueo', null);
        $this->assertNull($this->conversacion->fresh()->bloqueo_ml);
    }

    public function test_si_ml_no_contesta_queda_lo_ultimo_que_se_sabia(): void
    {
        $this->conversacion->update(['bloqueo_ml' => 'blocked_by_claim']);
        $this->codigoMl = 500;

        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")->assertJsonPath('bloqueo', fn ($t) => str_contains($t, 'reclamo'));
        $this->assertSame('blocked_by_claim', $this->conversacion->fresh()->bloqueo_ml);
    }

    public function test_las_preguntas_no_consultan_nada(): void
    {
        $pregunta = MercadoLibreConversacion::create([
            'tipo' => 'pregunta', 'comprador_ml_id' => '987', 'publicacion_id_ml' => 'MLA111', 'estado' => 'pendiente',
        ]);
        $this->getJson("/mensajeria/{$pregunta->id}/bloqueo")->assertOk()->assertJsonPath('bloqueo', null);
        Http::assertNothingSent();
    }

    /** En la bandeja dice el motivo del bloqueo en lugar de "Pendiente" (pedido del 28/12/2026). */
    public function test_la_bandeja_y_la_cabecera_dicen_el_motivo_en_vez_de_pendiente(): void
    {
        $fila = fn () => $this->getJson('/mensajeria/datatable?pestana=post_venta&draw=1&start=0&length=10')->assertOk()->json('data.0');

        $this->assertNull($fila()['bloqueo_etiqueta']);

        $this->conversacion->update(['bloqueo_ml' => 'blocked_by_claim']);
        $this->assertSame('Reclamo abierto', $fila()['bloqueo_etiqueta']);
        $this->assertSame('blocked_by_claim', $fila()['bloqueo_ml']);
        // Spec 136: bloqueada no queda "para responder".
        $this->assertSame('bloqueada', $fila()['estado_bandeja']['clave']);
        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertJsonPath('conversacion.bloqueo_etiqueta', 'Reclamo abierto');

        $this->conversacion->update(['bloqueo_ml' => 'blocked_by_cancelled_order', 'bloqueo_ml_revisado_en' => now()]);
        $this->assertSame('Venta cancelada', $fila()['bloqueo_etiqueta']);
        $this->getJson("/mensajeria/{$this->conversacion->id}/bloqueo")
            ->assertJsonPath('etiqueta', 'Venta cancelada')->assertJsonPath('motivo', 'blocked_by_cancelled_order');

        $this->conversacion->update(['bloqueo_ml' => 'blocked_by_algo_nuevo']);
        $this->assertSame('Bloqueada', $fila()['bloqueo_etiqueta']);
    }
}
