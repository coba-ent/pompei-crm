<?php

namespace Tests\Feature\Mensajeria;

use App\Jobs\EvaluarTandaMercadoLibre;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Bot\PreparaBot;
use Tests\TestCase;

/** Spec 126 (T029): pedir una sugerencia a mano y "No corresponde". */
class SugerenciasManualesTest extends TestCase
{
    use PreparaBot, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->prepararBot();
    }

    private function pedir()
    {
        return $this->postJson("/mensajeria/{$this->conversacion->id}/sugerencia");
    }

    private function soloVer(): void
    {
        $rol = Rol::create(['nombre' => 'Sólo ver']);
        $rol->permisos()->attach(Permiso::where('codigo', 'mensajeria.ver')->value('id'));
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);
        $this->actingAs($usuario);
    }

    public function test_pedir_a_mano_ignora_persona_reciente_ya_atendido_y_derivada(): void
    {
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->contestarCon($this->evaluar(), false, '2026-12-15 10:05');
        $this->mensaje('Cualquier cosa avisame', 'negocio', '2026-12-15 10:06');
        MercadoLibreSugerencia::query()->update(['deriva' => true]);
        $this->mensaje('necesito factura de nuevo', 'comprador', '2026-12-15 14:00');
        $this->assertSame('sin_accion', $this->evaluar()->estado);

        $this->pedir()->assertStatus(202);

        $s = MercadoLibreSugerencia::whereNotNull('pedida_por')->sole();
        $this->assertSame(['lista', 'factura', auth()->id()], [$s->estado, $s->caso, $s->pedida_por]);
        $this->assertNadaEnviado();
    }

    public function test_pedir_a_mano_no_saltea_la_regla_de_riesgo(): void
    {
        $this->mensaje('los voy a denunciar');
        $this->pedir()->assertStatus(202);

        $s = MercadoLibreSugerencia::sole();
        $this->assertSame(['persona', null, true], [$s->estado, $s->texto_sugerido, $s->deriva]);
    }

    public function test_un_cierre_pedido_a_mano_explica_que_no_hace_falta_contestar(): void
    {
        $this->mensaje('Muchas gracias');
        $this->pedir()->assertStatus(202);

        $this->getJson("/mensajeria/{$this->conversacion->id}")
            ->assertJsonPath('conversacion.sugerencias.0.estado', 'persona')
            ->assertJsonPath('conversacion.sugerencias.0.motivo', 'Parece un mensaje de cierre, no hace falta contestar.');
    }

    public function test_dos_clics_no_generan_dos_veces(): void
    {
        Queue::fake();
        $this->mensaje('necesito factura');
        $this->pedir()->assertStatus(202);
        $this->pedir()->assertStatus(202);

        Queue::assertPushed(EvaluarTandaMercadoLibre::class, 1);
        $this->assertDatabaseCount('ml_sugerencias', 1);
    }

    public function test_rechazos(): void
    {
        $this->mensaje('Hola, ya sale', 'negocio');
        $this->pedir()->assertStatus(422)->assertJsonPath('ok', false);

        $this->mensaje('necesito factura', 'comprador', '2026-12-15 15:01');
        $this->conversacion->update(['tipo' => 'pregunta']);
        $this->pedir()->assertStatus(422);

        $this->conversacion->update(['tipo' => 'post_venta']);
        MercadoLibreBotConfiguracion::actual()->update(['activo' => false]);
        $this->pedir()->assertStatus(422)->assertJsonPath('message', 'El bot está apagado.');
        $this->assertDatabaseCount('ml_sugerencias', 0);
    }

    public function test_descartar_cierra_solo_la_gestion_que_creo_esa_sugerencia(): void
    {
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->evaluar();
        $this->mensaje('llegó roto', 'comprador', '2026-12-15 11:00');
        $danado = $this->evaluar();

        $this->postJson("/mensajeria/sugerencias/{$danado->id}/descartar")->assertOk();

        $this->assertSame(auth()->id(), $danado->fresh()->descartada_por);
        $this->assertEquals(['factura' => 'abierta', 'cambio' => 'descartada'], MercadoLibreGestion::pluck('estado', 'tipo')->all());
        $this->getJson("/mensajeria/{$this->conversacion->id}")
            ->assertJsonCount(1, 'conversacion.sugerencias')->assertJsonCount(1, 'conversacion.gestiones');

        $this->postJson("/mensajeria/sugerencias/{$danado->id}/descartar")->assertStatus(422);
    }

    /** El descarte es un error del bot: decidir de nuevo sobre la misma tanda no lo puede borrar del informe. */
    public function test_un_descarte_sigue_contando_aunque_se_decida_de_nuevo(): void
    {
        $this->mensaje('necesito factura');
        $s = $this->evaluar();
        $this->postJson("/mensajeria/sugerencias/{$s->id}/descartar")->assertOk();
        $this->pedir()->assertStatus(202);

        $this->assertNull($s->fresh()->reemplazada_en);
        $informe = app(\App\Services\MercadoLibre\Bot\InformeSugerencias::class)->armar(now()->subDay(), now()->addDay());
        $this->assertSame(1, $informe['casos']['factura']['descartada']);
    }

    public function test_sin_permiso_de_responder_no_puede_pedir_ni_descartar_ni_ve_los_botones(): void
    {
        $this->mensaje('necesito factura');
        $s = $this->evaluar();
        $this->soloVer();

        $this->pedir()->assertForbidden();
        $this->postJson("/mensajeria/sugerencias/{$s->id}/descartar")->assertForbidden();
        $this->get('/mensajeria')->assertOk()->assertDontSee('btn-pedir-sugerencia', false);
        $this->getJson("/mensajeria/{$this->conversacion->id}")->assertJsonPath('conversacion.sugerencias.0.caso', 'factura');
    }
}
