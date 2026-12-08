<?php

namespace Tests\Feature\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Spec 118 — webhook: respuestas del cliente y rechazos de marketing de Meta. */
class WebhookSeguimientosTest extends TestCase
{
    use ConSeguimientos;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararSeguimientos();
        $this->fakeMeta();
    }

    private function enviado(): Seguimiento
    {
        $s = $this->programarPresupuesto($this->presupuestoPendiente());
        $this->artisan('seguimientos:procesar')->assertSuccessful();

        return $s->refresh();
    }

    private function estado(string $wamid, string $status, ?int $codigo = null): array
    {
        $extra = $codigo ? ['errors' => [['code' => $codigo, 'title' => 'x', 'message' => 'x']]] : [];

        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '5556667778', 'changes' => [[
            'field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'statuses' => [$extra + [
                'id' => $wamid, 'status' => $status, 'timestamp' => (string) now()->timestamp, 'recipient_id' => '5492494015745',
            ]]],
        ]]]]];
    }

    private function entrante(string $id, string $texto, ?Carbon $cuando = null): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '5556667778', 'changes' => [[
            'field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'contacts' => [['profile' => ['name' => 'Juan'], 'wa_id' => '5492494015745']], 'messages' => [[
                'id' => $id, 'from' => '5492494015745', 'timestamp' => (string) ($cuando ?? now())->timestamp, 'type' => 'text', 'text' => ['body' => $texto],
            ]]],
        ]]]]];
    }

    public function test_entrante_dentro_de_7_dias_marca_respondido(): void
    {
        $s = $this->enviado();
        Carbon::setTestNow(now()->addDays(2));

        $this->webhook($this->entrante('wamid.R1', 'Sí, lo confirmo la semana que viene'))->assertOk();

        $s->refresh();
        $this->assertNotNull($s->respondido_en);
        $this->assertSame('Sí, lo confirmo la semana que viene', $s->respuesta->cuerpo);
        $this->assertSame('respondido', $s->estadoVisible()['clave']);
    }

    public function test_entrante_despues_de_7_dias_no_cuenta(): void
    {
        $s = $this->enviado();
        Carbon::setTestNow(now()->addDays(8));

        $this->webhook($this->entrante('wamid.R2', 'hola'))->assertOk();

        $this->assertNull($s->refresh()->respondido_en);
    }

    public function test_baja_de_marketing_marca_al_cliente_y_cancela_sus_programados(): void
    {
        $s = $this->enviado();
        $otro = $this->programarPresupuesto($this->presupuestoPendiente([], $s->cliente), now()->addDays(3));

        $this->webhook($this->estado($s->mensaje->wamid, 'failed', 131050))->assertOk();

        $s->refresh();
        $this->assertSame(MotivoSeguimiento::MarketingRechazado, $s->motivo);
        $this->assertSame('fallido', $s->estadoVisible()['clave']);
        $this->assertTrue($s->cliente->refresh()->no_enviar_seguimientos);
        $this->assertSame(EstadoSeguimiento::Cancelado, $otro->refresh()->estado);
        $this->assertSame(MotivoSeguimiento::ClienteNoAcepta, $otro->motivo);
    }

    public function test_tope_de_marketing_deja_motivo_propio(): void
    {
        $s = $this->enviado();

        $this->webhook($this->estado($s->mensaje->wamid, 'failed', 131049))->assertOk();

        $this->assertSame(MotivoSeguimiento::LimiteMarketing, $s->refresh()->motivo);
        $this->assertFalse($s->cliente->refresh()->no_enviar_seguimientos);
    }
}
