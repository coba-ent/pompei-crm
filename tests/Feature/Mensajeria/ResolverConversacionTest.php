<?php

namespace Tests\Feature\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Spec 130: sacar de Pendientes lo que no necesita respuesta. */
class ResolverConversacionTest extends TestCase
{
    use PreparaMensajeria, RefreshDatabase;

    private MercadoLibreConversacion $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->c = MercadoLibreConversacion::create([
            'tipo' => 'post_venta', 'pack_id_ml' => '777', 'comprador_ml_id' => '987', 'comprador_nickname' => 'DON', 'estado' => 'pendiente',
        ]);
        $this->mensaje('negocio', 20);
        $this->mensaje('comprador', 10, 'Gracias recibido');
    }

    private function mensaje(string $origen, int $haceMinutos, string $texto = 'hola'): MercadoLibreMensaje
    {
        $m = $this->c->mensajes()->create(['ml_id' => uniqid('m'), 'origen' => $origen, 'texto' => $texto, 'enviado_en' => now()->subMinutes($haceMinutos)]);
        $this->recalcular();

        return $m;
    }

    private function recalcular(): void
    {
        $this->c->refresh()->recalcularEstado();
        $this->c->save();
    }

    private function cambiar(string $estado, ?int $ultimo = null): TestResponse
    {
        return $this->patchJson("/mensajeria/{$this->c->id}/estado", ['estado' => $estado, 'ultimo_mensaje_id' => $ultimo ?? $this->c->ultimoMensaje()->id]);
    }

    public function test_resuelve_sin_enviar_nada_y_sale_de_pendientes(): void
    {
        Http::fake();
        $gestion = $this->c->gestiones()->create(['tipo' => 'cambio', 'detalle' => 'x', 'estado' => 'abierta']);
        $this->getJson('/mensajeria/notificaciones')->assertJsonCount(1, 'items');

        $this->cambiar('resuelta')->assertOk();

        Http::assertNothingSent();
        $this->assertSame('resuelta', $this->c->refresh()->estado);
        $this->assertSame('abierta', $gestion->refresh()->estado);
        $this->getJson("/mensajeria/{$this->c->id}")->assertJsonPath('conversacion.resuelta_por', auth()->user()->name)
            ->assertJsonPath('conversacion.estado', 'resuelta');
        $this->getJson('/mensajeria/actualizaciones')->assertJsonPath('pendientes', 0);
        $this->getJson('/mensajeria/notificaciones')->assertJsonCount(0, 'items');
        $this->getJson('/mensajeria/datatable?draw=1&start=0&length=10&estado=pendiente')->assertJsonPath('pendientes', 0)->assertJsonCount(0, 'data');
        $this->getJson('/mensajeria/datatable?draw=1&start=0&length=10&estado=respondida')->assertJsonPath('data.0.estado', 'resuelta');
    }

    private function anotar(string $tipo): \App\Models\Integraciones\MercadoLibreGestion
    {
        return $this->c->gestiones()->create(['tipo' => $tipo, 'detalle' => 'x', 'estado' => 'abierta']);
    }

    private function resolverCon(array $ids): TestResponse
    {
        return $this->patchJson("/mensajeria/{$this->c->id}/estado", ['estado' => 'resuelta', 'ultimo_mensaje_id' => $this->c->ultimoMensaje()->id, 'gestiones' => $ids]);
    }

    /** Un solo Resolver: conversación y lo que se dio por hecho. Deshacerlo, también con uno solo. */
    public function test_resolver_cierra_lo_hecho_y_volver_a_pendiente_lo_reabre(): void
    {
        $factura = $this->anotar('factura');
        $cambio = $this->anotar('cambio');

        $this->resolverCon([$factura->id])->assertOk();

        $this->assertSame(['resuelta', 'resuelta', 'abierta'], [$this->c->refresh()->estado, $factura->refresh()->estado, $cambio->refresh()->estado]);
        $this->assertSame(auth()->id(), $factura->cerrada_por);
        $gestiones = collect($this->getJson("/mensajeria/{$this->c->id}")->json('conversacion.gestiones'))->keyBy('tipo');
        $this->assertSame(['Factura resuelta', 'Reabrir la factura'], [$gestiones['factura']['etiqueta'], $gestiones['factura']['reabrir']]);
        $this->assertSame('Cambio pendiente', $gestiones['cambio']['etiqueta']);

        // Lo que falta se cierra después con el mismo botón, y no es parte de lo que se deshace.
        $this->travel(5)->minutes();
        $this->resolverCon([$cambio->id])->assertOk();
        $this->assertSame(['resuelta', 'resuelta'], [$this->c->refresh()->estado, $cambio->refresh()->estado]);

        $this->cambiar('pendiente')->assertOk();
        $this->assertSame(['pendiente', 'abierta', 'resuelta'], [$this->c->refresh()->estado, $factura->refresh()->estado, $cambio->refresh()->estado]);
    }

    public function test_en_una_contestada_resuelve_solo_lo_anotado(): void
    {
        $factura = $this->anotar('factura');
        $this->mensaje('negocio', 0);

        $this->resolverCon([$factura->id])->assertOk();
        $this->assertSame(['respondida', 'resuelta'], [$this->c->refresh()->estado, $factura->refresh()->estado]);
        $this->resolverCon([$factura->id])->assertStatus(409);
    }

    public function test_no_cierra_nada_si_entro_un_mensaje_ni_toca_gestiones_ajenas(): void
    {
        $factura = $this->anotar('factura');
        $otra = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'pack_id_ml' => '778', 'comprador_ml_id' => '988', 'estado' => 'pendiente'])
            ->gestiones()->create(['tipo' => 'factura', 'detalle' => 'x', 'estado' => 'abierta']);
        $visto = $this->c->ultimoMensaje()->id;
        $this->mensaje('comprador', 1, 'Esperá');

        $this->patchJson("/mensajeria/{$this->c->id}/estado", ['estado' => 'resuelta', 'ultimo_mensaje_id' => $visto, 'gestiones' => [$factura->id]])->assertStatus(409);
        $this->assertSame('abierta', $factura->refresh()->estado);

        $this->resolverCon([$otra->id])->assertOk();
        $this->assertSame('abierta', $otra->refresh()->estado);
    }

    public function test_releer_lo_mismo_la_deja_resuelta_y_un_mensaje_nuevo_la_devuelve(): void
    {
        $this->cambiar('resuelta')->assertOk();

        $ultimo = $this->c->ultimoMensaje();
        app(RecepcionMensajeMercadoLibre::class)->registrarMensajesPost([
            ['id' => $ultimo->ml_id, 'from' => ['user_id' => 987], 'text' => $ultimo->texto, 'message_date' => ['created' => $ultimo->enviado_en->toJSON()]],
        ], '777');
        $this->assertSame('resuelta', $this->c->refresh()->estado);

        app(RecepcionMensajeMercadoLibre::class)->registrarMensajesPost([
            ['id' => 'nuevo', 'from' => ['user_id' => 987], 'text' => 'Una cosa más', 'message_date' => ['created' => now()->toJSON()]],
        ], '777');
        $this->assertSame('pendiente', $this->c->refresh()->estado);
    }

    public function test_no_resuelve_si_entro_un_mensaje_que_no_estaba_a_la_vista(): void
    {
        $visto = $this->c->ultimoMensaje()->id;
        $this->mensaje('comprador', 1, 'Esperá, vino roto');

        $this->cambiar('resuelta', $visto)->assertStatus(409)->assertJsonPath('message', 'Entró un mensaje nuevo: miralo antes de resolver.');
        $this->assertSame('pendiente', $this->c->refresh()->estado);
    }

    public function test_vuelve_a_pendiente_y_sigue_asi(): void
    {
        $this->cambiar('pendiente')->assertStatus(409);
        $this->cambiar('resuelta')->assertOk();
        $this->cambiar('resuelta')->assertStatus(409);
        $this->cambiar('pendiente')->assertOk();
        $this->recalcular();

        $this->assertSame('pendiente', $this->c->refresh()->estado);
        $this->assertNull($this->c->resuelta_en);
    }

    public function test_una_contestada_no_se_puede_resolver_y_contestar_una_resuelta_la_deja_respondida(): void
    {
        $this->cambiar('resuelta')->assertOk();
        $this->mensaje('negocio', 0);
        $this->assertSame('respondida', $this->c->refresh()->estado);
        $this->cambiar('resuelta')->assertStatus(409);
    }

    public function test_valida_y_exige_permiso_de_responder(): void
    {
        $this->cambiar('cerrada')->assertStatus(422);
        $this->patchJson("/mensajeria/{$this->c->id}/estado", ['estado' => 'resuelta'])->assertStatus(422);

        $rol = Rol::create(['nombre' => 'Mira']);
        $rol->permisos()->attach(Permiso::where('codigo', 'mensajeria.ver')->value('id'));
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);
        $this->actingAs($usuario);

        $this->cambiar('resuelta')->assertForbidden();
        $this->get('/mensajeria')->assertOk()->assertDontSee('id="btn-mensajeria-resolver"', false)->assertDontSee('id="btn-mensajeria-reabrir"', false);
    }
}
