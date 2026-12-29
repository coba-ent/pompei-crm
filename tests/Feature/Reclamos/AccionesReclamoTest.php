<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoAccion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 136, US5 y US6 — lo que mueve plata lo propone el bot y lo ejecuta una persona con permiso. */
class AccionesReclamoTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    private MercadoLibreReclamo $reclamo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
        $this->conAcciones(['allow_return', 'allow_partial_refund', 'refund', 'send_message_to_complainant']);
        $this->sincronizar();
        $this->reclamo = MercadoLibreReclamo::firstOrFail();
    }

    private function conAcciones(array $acciones, array $cambios = []): void
    {
        static $n = 0;
        $n++;
        $this->mlReclamos[77] = $this->reclamoMl(77, $cambios + ['last_updated' => now()->addMinutes($n)->format('Y-m-d\TH:i:s.vP')],
            array_map(fn ($a) => $this->accion($a), $acciones));
        $this->mlDetalles[77] = ['action_responsible' => 'respondent'];
    }

    private function accionar(string $accion, array $datos = [])
    {
        return $this->post("/mensajeria/reclamos/{$this->reclamo->id}/acciones/{$accion}", $datos, ['Accept' => 'application/json']);
    }

    /** @return list<string> */
    private function escrituras(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])->filter(fn (Request $r) => $r->method() === 'POST')
            ->map(fn (Request $r) => preg_replace('#^.*/post-purchase/v\d#', '', parse_url($r->url(), PHP_URL_PATH)))->values()->all();
    }

    public function test_la_ficha_trae_la_propuesta_del_bot_segun_el_motivo(): void
    {
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertOk()
            ->assertJsonPath('ficha.grupo', 'danado')
            ->assertJsonPath('ficha.puede_resolver', true)
            ->assertJsonPath('ficha.propuesta.acciones.0.accion', 'reembolso_parcial')
            ->assertJsonPath('ficha.propuesta.acciones.1.accion', 'aceptar_devolucion')
            ->assertJsonPath('ficha.propuesta.acciones.2.accion', 'devolver_dinero');
        $this->assertSame([], $this->escrituras()); // proponer no escribe nada
    }

    public function test_aceptar_la_devolucion_llama_a_ml_y_queda_registrado(): void
    {
        $this->accionar('aceptar_devolucion')->assertOk()->assertJsonPath('ok', true);

        $this->assertSame(['/claims/77/expected-resolutions/allow-return'], $this->escrituras());
        $a = MercadoLibreReclamoAccion::sole();
        $this->assertSame(['aceptar_devolucion', 'ok', auth()->id()], [$a->accion, $a->resultado, $a->user_id]);
    }

    public function test_reembolso_parcial_solo_con_una_oferta_vigente_y_nunca_el_100(): void
    {
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}/ofertas-reembolso")->assertOk()
            ->assertJsonPath('ofertas.0.porcentaje', 50)->assertJsonPath('recomendado', 25)->assertJsonCount(2, 'ofertas');

        $this->accionar('reembolso_parcial', ['porcentaje' => 100])->assertStatus(422);
        $this->accionar('reembolso_parcial', ['porcentaje' => 35])->assertStatus(422);
        $this->assertSame([], $this->escrituras());

        $this->accionar('reembolso_parcial', ['porcentaje' => 25])->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/expected-resolutions/partial-refund') && (float) $r['percentage'] === 25.0);
        $this->assertSame(['porcentaje' => 25, 'importe' => 2500], MercadoLibreReclamoAccion::sole()->detalle);
    }

    public function test_devolver_el_dinero_pide_confirmacion(): void
    {
        $this->accionar('devolver_dinero')->assertStatus(422);
        $this->accionar('devolver_dinero', ['confirmo' => 1])->assertOk();
        $this->assertSame(['/claims/77/expected-resolutions/refund'], $this->escrituras());
    }

    public function test_si_ml_ya_no_la_ofrece_no_hace_nada(): void
    {
        $this->conAcciones(['send_message_to_complainant']);
        $this->accionar('aceptar_devolucion')->assertStatus(409);
        $this->assertSame([], $this->escrituras());
        $this->assertSame(0, MercadoLibreReclamoAccion::count());
    }

    public function test_si_ml_falla_queda_el_error(): void
    {
        $this->mlCodigoAccion = 400;
        $this->accionar('aceptar_devolucion')->assertStatus(502)->assertJsonPath('message', fn ($m) => str_contains($m, 'Mercado Libre'));
        $this->assertSame('error', MercadoLibreReclamoAccion::sole()->resultado);
    }

    public function test_sin_permiso_no_puede(): void
    {
        $vendedor = User::factory()->create();
        $rol = Rol::create(['nombre' => 'Vendedor']);
        $rol->permisos()->attach(Permiso::whereIn('codigo', ['mensajeria.ver', 'mensajeria.responder'])->pluck('id'));
        $vendedor->roles()->attach($rol->id);
        $this->actingAs($vendedor);

        $this->accionar('aceptar_devolucion')->assertForbidden();
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertOk()
            ->assertJsonPath('ficha.puede_resolver', false)->assertJsonPath('ficha.propuesta', null);
        $this->assertSame([], $this->escrituras());
    }

    public function test_revision_de_la_devolucion_ok_manda_un_objeto_vacio(): void
    {
        $this->conAcciones(['return_review_ok', 'return_review_fail']);
        $this->sincronizar();
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertJsonPath('ficha.propuesta.acciones.0.accion', 'revision_ok');

        $this->accionar('revision_ok')->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/returns/9001/return-review') && $r->body() === '{}');
    }

    public function test_revision_con_falla_sube_fotos_y_las_manda(): void
    {
        $this->conAcciones(['return_review_ok', 'return_review_fail']);

        $this->accionar('revision_falla', ['motivo' => 'SRF2', 'mensaje' => 'Llegó roto'])->assertStatus(422); // SRF2 exige foto
        $this->assertSame([], $this->escrituras());

        $this->mlCodigoSubidaDevolucion = 400;
        $this->accionar('revision_falla', ['motivo' => 'SRF2', 'mensaje' => 'Llegó roto', 'fotos' => [UploadedFile::fake()->image('roto.jpg')]])->assertStatus(502);
        $this->assertNotContains('/returns/9001/return-review', $this->escrituras()); // falló la foto: no se manda la revisión

        $this->mlCodigoSubidaDevolucion = 200;
        $this->accionar('revision_falla', ['motivo' => 'SRF2', 'mensaje' => 'Llegó roto', 'fotos' => [UploadedFile::fake()->image('roto.jpg')]])->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/return-review') && ($r->data()[0]['reason'] ?? null) === 'SRF2'
            && count($r->data()[0]['attachments'] ?? []) === 1 && $r->data()[0]['message'] === 'Llegó roto');
    }
}
