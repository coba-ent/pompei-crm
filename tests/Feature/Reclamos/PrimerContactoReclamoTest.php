<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreReclamo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 136, US2 — el bot escribe el primer mensaje del reclamo: texto fijo por motivo y zona, sin plata, una sola vez. */
class PrimerContactoReclamoTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
        $this->crearOrden(['payload' => ['shipping' => ['id' => 44001]]]);
    }

    private function prender(): void
    {
        $config = MercadoLibreBotConfiguracion::actual();
        $config->update(['activo' => true]);
        $config->cambiarPrimerContactoReclamos(true, auth()->id());
        $this->travel(1)->minutes();
    }

    private function nuevo(int $id, string $motivo, array $cambios = [], ?array $acciones = null): void
    {
        $this->mlReclamos[$id] = $this->reclamoMl($id, $cambios + [
            'reason_id' => $motivo,
            'date_created' => now('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i:s.vP'),
            'last_updated' => now('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i:s.vP'),
        ], $acciones ?? [$this->accion('send_message_to_complainant', true)]);
        $this->mlDetalles[$id] = ['action_responsible' => 'respondent'];
    }

    /** @return list<array{receiver_role: string, message: string}> */
    private function enviados(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])
            ->filter(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/actions/send-message'))
            ->map(fn (Request $r) => $r->data())->values()->all();
    }

    private function escriturasDePlata(): int
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])
            ->filter(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), 'expected-resolutions'))->count();
    }

    public function test_apagado_no_escribe_nada(): void
    {
        $this->nuevo(10, 'PDD9939');
        $this->sincronizar();

        $this->assertSame([], $this->enviados());
        $this->assertNull(MercadoLibreReclamo::sole()->primer_contacto_estado);
    }

    public function test_arrepentimiento_sale_con_su_texto_y_queda_del_bot(): void
    {
        $this->prender();
        $this->nuevo(11, 'PDD9939');
        $this->sincronizar();

        $enviados = $this->enviados();
        $this->assertCount(1, $enviados);
        $this->assertSame('complainant', $enviados[0]['receiver_role']);
        $this->assertSame(config('bot_mensajeria.reclamos.textos.arrepentimiento.cualquiera'), $enviados[0]['message']);
        $this->assertSame(0, $this->escriturasDePlata());

        $r = MercadoLibreReclamo::sole();
        $this->assertSame('arrepentimiento', $r->grupo);
        $this->assertSame('enviado', $r->primer_contacto_estado);
        $this->assertTrue((bool) $r->mensajes()->where('remitente_rol', 'respondent')->value('del_bot'));

        // Una sola vez: otra sincronización no vuelve a escribir.
        $this->sincronizar();
        $this->assertCount(1, $this->enviados());

        $this->getJson("/mensajeria/reclamos/{$r->id}")->assertOk()
            ->assertJsonPath('ficha.primer_contacto.estado', 'enviado')
            ->assertJsonPath('ficha.grupo', 'arrepentimiento')
            ->assertJsonPath('ficha.mensajes.0.del_bot', true);
    }

    public function test_danado_usa_la_zona_y_sin_zona_queda_para_una_persona(): void
    {
        $this->prender();
        $this->mlEnvio = ['logistic_type' => 'self_service', 'receiver_address' => ['state' => ['name' => 'Córdoba'], 'city' => ['name' => 'Don Bosco']]];
        $this->nuevo(12, 'PDD9947');
        $this->sincronizar();

        $this->assertSame(config('bot_mensajeria.reclamos.textos.danado.flex'), $this->enviados()[0]['message']);
        $this->getJson('/mensajeria/reclamos/'.MercadoLibreReclamo::sole()->id)->assertJsonPath('ficha.zona.clave', 'flex');
    }

    public function test_danado_sin_zona_no_sale(): void
    {
        $this->prender();
        $this->nuevo(13, 'PDD9947');
        $this->sincronizar();

        $this->assertSame([], $this->enviados());
        $r = MercadoLibreReclamo::sole();
        $this->assertSame('no_sale', $r->primer_contacto_estado);
        $this->assertStringContainsString('Flex o Mercado Envíos', $r->primer_contacto_motivo);
    }

    public function test_no_sale_si_no_encaja_si_ya_se_escribio_o_sin_permiso_de_ml(): void
    {
        $this->prender();
        $this->nuevo(14, 'PDD0000');                                        // sin grupo
        $this->nuevo(15, 'PDD9939', [], []);                                // ML no deja escribir
        $this->nuevo(16, 'PDD9939', ['stage' => 'dispute']);                // mediación
        $this->nuevo(17, 'PDD9939', ['type' => 'cancel_purchase']);         // no es un reclamo
        $this->sincronizar();

        $this->assertSame([], $this->enviados());
        $this->assertSame(4, MercadoLibreReclamo::where('primer_contacto_estado', 'no_sale')->count());
    }

    public function test_los_reclamos_abiertos_antes_de_prenderlo_no_reciben_nada(): void
    {
        $this->nuevo(18, 'PDD9939');
        $this->travel(5)->minutes();
        $this->prender();
        $this->sincronizar();

        $this->assertSame([], $this->enviados());
        $this->assertNull(MercadoLibreReclamo::sole()->primer_contacto_estado);
    }

    public function test_si_ml_falla_queda_fallido_y_no_reintenta(): void
    {
        $this->prender();
        $this->mlCodigoEnvio = 400;
        $this->nuevo(19, 'PDD9939');
        $this->sincronizar();

        $this->assertSame('fallido', MercadoLibreReclamo::sole()->primer_contacto_estado);
        $this->mlCodigoEnvio = 201;
        $this->sincronizar();
        $this->assertCount(1, $this->enviados()); // el intento fallido, y ninguno más
    }

    public function test_tope_del_dia(): void
    {
        config(['bot_mensajeria.reclamos.tope_por_dia' => 1]);
        $this->prender();
        $this->nuevo(20, 'PDD9939');
        $this->nuevo(21, 'PDD9939');
        $this->sincronizar();

        $this->assertCount(1, $this->enviados());
        $this->assertSame(1, MercadoLibreReclamo::where('primer_contacto_estado', 'no_sale')->where('primer_contacto_motivo', 'like', 'Tope del día%')->count());
    }
}
