<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 134, US4 — sincronización de reclamos (sólo lectura). */
class SincronizarReclamosTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
    }

    public function test_alta_con_detalle_vinculos_mensajes_y_fechas_en_utc(): void
    {
        $orden = $this->crearOrden();
        $conv = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => '555000111', 'ml_orden_id' => $orden->id, 'estado' => 'pendiente']);

        $this->mlReclamos[5643016430] = $this->reclamoMl(5643016430, [], [$this->accion('send_message_to_complainant', true, '2026-12-29T22:43:00.000-04:00')]);
        $this->mlDetalles[5643016430] = ['action_responsible' => 'respondent', 'title' => 'Tenés que responder', 'due_date' => '2026-12-29T22:43:00.000-04:00'];
        $this->mlMensajes[5643016430] = [
            ['sender_role' => 'complainant', 'receiver_role' => 'respondent', 'message' => 'Llegó roto', 'hash' => 'h1', 'message_date' => '2026-12-27T10:05:00.000-04:00',
                'attachments' => [['filename' => 'foto_1.jpg', 'original_filename' => 'IMG.jpg', 'type' => 'image/jpeg', 'size' => 10]]],
        ];

        $this->mlReclamos[5600000001] = $this->reclamoMl(5600000001, ['status' => 'closed', 'resource_id' => 1]);
        $this->sincronizar(true);
        $this->assertSame(2, MercadoLibreReclamo::count());

        $r = MercadoLibreReclamo::where('ml_claim_id', 5643016430)->firstOrFail();
        $this->assertSame($orden->id, $r->ml_orden_id);
        $this->assertSame($conv->id, $r->ml_conversacion_id);
        $this->assertTrue($r->espera_a_pompei);
        $this->assertSame('Llegó dañado', $r->motivo_texto);
        $this->assertSame('2026-12-30 02:43:00', $r->accion_obligatoria_vence_en->utc()->format('Y-m-d H:i:s'));
        $this->assertNotNull($r->novedad_en);
        $this->assertSame(1, $r->mensajes()->count());
        $this->assertSame($r->id, $conv->fresh()->reclamoAbierto?->id);

        // Una segunda corrida no duplica mensajes ni marca novedad.
        $novedad = $r->novedad_en;
        $this->travel(5)->minutes();
        $this->sincronizar();
        $this->assertSame(1, MercadoLibreReclamoMensaje::count());
        $this->assertTrue($novedad->equalTo($r->fresh()->novedad_en));

        // La carga inicial pide los de 90 días; ninguna escritura hacia Mercado Libre.
        Http::assertSent(fn (Request $q) => str_contains(urldecode($q->url()), 'range=date_created:after:') && str_contains($q->url(), 'status=closed'));
        Http::assertNotSent(fn (Request $q) => $q->method() !== 'GET');
    }

    public function test_cierre_de_uno_que_ya_no_figura_abierto_y_reapertura(): void
    {
        $this->mlReclamos[1] = $this->reclamoMl(1, ['resource_id' => 999]);
        $this->sincronizar();
        $this->assertNull(MercadoLibreReclamo::first()->ml_orden_id);

        $this->mlReclamos[1] = $this->reclamoMl(1, ['resource_id' => 999, 'status' => 'closed', 'last_updated' => '2026-12-28T10:00:00.000-04:00',
            'resolution' => ['reason' => 'payment_refunded', 'benefited' => ['complainant'], 'date_created' => '2026-12-28T10:00:00.000-04:00']]);
        $this->sincronizar();
        $r = MercadoLibreReclamo::first();
        $this->assertSame('closed', $r->estado);
        $this->assertFalse($r->espera_a_pompei);
        $this->assertSame('payment_refunded', $r->resolucion['reason']);

        $this->mlReclamos[1] = $this->reclamoMl(1, ['resource_id' => 999, 'stage' => 'recontact', 'last_updated' => '2026-12-28T12:00:00.000-04:00']);
        $this->mlDetalles[1] = ['action_responsible' => 'seller'];
        $this->sincronizar();
        $r->refresh();
        $this->assertSame('opened', $r->estado);
        $this->assertTrue($r->espera_a_pompei);
        $this->assertNull($r->cerrado_en);
    }

    public function test_ml_caido_no_cambia_nada(): void
    {
        $this->mlReclamos[1] = $this->reclamoMl(1);
        $this->sincronizar();
        $this->mlCaido = true;
        $this->sincronizar();

        $this->assertSame('opened', MercadoLibreReclamo::first()->estado);
    }

    public function test_cancelacion_se_guarda_pero_no_espera(): void
    {
        $this->mlReclamos[2] = $this->reclamoMl(2, ['type' => 'cancel_purchase'], [$this->accion('send_message_to_complainant', true, '2026-12-29T22:43:00.000-04:00')]);
        $this->sincronizar();

        $this->assertFalse(MercadoLibreReclamo::first()->espera_a_pompei);
    }
}
