<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 136 — pestaña Reclamos de la bandeja y avisos `claims` de Mercado Libre. */
class BandejaReclamosTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
    }

    private function bandeja(string $buscar = '')
    {
        return $this->getJson('/mensajeria/reclamos/bandeja?'.http_build_query([
            'draw' => 1, 'start' => 0, 'length' => 25, 'search' => ['value' => $buscar, 'regex' => 'false'],
            'columns' => [['data' => '', 'name' => 'comprador', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']]],
        ]))->assertOk();
    }

    public function test_lo_que_espera_a_pompei_primero_y_sin_cancelaciones(): void
    {
        $this->mlReclamos[7001] = $this->reclamoMl(7001, [], [$this->accion('send_message_to_complainant')]);
        $this->mlDetalles[7001] = ['action_responsible' => 'complainant'];
        $this->mlReclamos[7002] = $this->reclamoMl(7002, [], [$this->accion('send_message_to_complainant', true, now()->addHours(5)->format('Y-m-d\TH:i:s.vP'))]);
        $this->mlDetalles[7002] = ['action_responsible' => 'respondent'];
        $this->mlReclamos[7003] = $this->reclamoMl(7003, ['type' => 'cancel_purchase']);
        $this->sincronizar();

        $r = $this->bandeja();
        $this->assertSame(['7002', '7001'], array_column($r->json('data'), 'reclamo'));
        $r->assertJsonPath('data.0.estado_bandeja.clave', 'para_responder')
            ->assertJsonPath('data.0.estado_bandeja.motivo', fn ($m) => str_starts_with($m, 'Vence en'))
            ->assertJsonPath('data.1.estado_bandeja.clave', 'espera_comprador')
            ->assertJsonPath('contadores.reclamos', 1);

        $this->assertSame(['7001'], array_column($this->bandeja('7001')->json('data'), 'reclamo'));
    }

    public function test_el_aviso_claims_relee_el_reclamo(): void
    {
        $this->mlReclamos[55] = $this->reclamoMl(55);
        $this->notificar('claims', '/post-purchase/v1/claims/55')->assertOk();

        $this->assertSame(1, MercadoLibreReclamo::where('ml_claim_id', 55)->count());
    }

    public function test_un_aviso_de_otra_cuenta_se_ignora(): void
    {
        $this->mlReclamos[56] = $this->reclamoMl(56);
        $this->postJson('/webhooks/mercadolibre', [
            'resource' => '/post-purchase/v1/claims/56', 'user_id' => 999, 'topic' => 'claims_actions',
            'application_id' => 123456789012, 'attempts' => 1,
        ])->assertOk();

        $this->assertSame(0, MercadoLibreReclamo::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/claims/56'));
    }
}
