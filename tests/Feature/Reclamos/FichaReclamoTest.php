<?php

namespace Tests\Feature\Reclamos;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoMensaje;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 134, US2 — la ficha del reclamo. */
class FichaReclamoTest extends TestCase
{
    use RefreshDatabase, SimulaReclamosMl;

    private MercadoLibreReclamo $reclamo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararMensajeria();
        $this->simularMl();
        $this->reclamo = MercadoLibreReclamo::create([
            'ml_claim_id' => 77, 'tipo' => 'mediations', 'estado' => 'opened', 'etapa' => 'claim', 'motivo_id' => 'PDD9947',
            'responsable_accion' => 'respondent', 'espera_a_pompei' => true, 'abierto_en' => now(), 'sincronizado_en' => now(),
            'acciones' => [['action' => 'send_message_to_complainant', 'mandatory' => true, 'due_date' => null]],
            'accion_obligatoria' => 'send_message_to_complainant', 'accion_obligatoria_vence_en' => now()->addDay(),
        ]);
        MercadoLibreReclamoMensaje::create(['ml_reclamo_id' => $this->reclamo->id, 'hash' => 'h1', 'remitente_rol' => 'complainant',
            'texto' => 'Llegó roto', 'enviado_en' => now(), 'adjuntos' => [['filename' => 'foto_1.jpg', 'original_filename' => 'IMG.jpg', 'type' => 'image/jpeg', 'size' => 1]]]);
    }

    public function test_datos_mensajes_y_a_quien_se_responde(): void
    {
        $r = $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertOk()
            ->assertJsonPath('ficha.tipo_texto', 'Reclamo')
            ->assertJsonPath('ficha.motivo', 'Producto distinto o defectuoso')
            ->assertJsonPath('ficha.responsable', 'Pompei')
            ->assertJsonPath('ficha.puede_responder', 'complainant')
            ->assertJsonPath('ficha.obligatoria', true)
            ->assertJsonPath('ficha.releer', false)
            ->assertJsonPath('ficha.mensajes.0.remitente', 'Comprador');

        $this->getJson($r->json('ficha.mensajes.0.adjuntos.0.url'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline; filename="IMG.jpg"');
        $this->get("/mensajeria/reclamos/{$this->reclamo->id}/adjuntos/ajeno.pdf")->assertNotFound();
    }

    public function test_mediador_sin_accion_y_cerrado(): void
    {
        $this->reclamo->update(['etapa' => 'dispute', 'acciones' => [['action' => 'send_message_to_mediator', 'mandatory' => false, 'due_date' => null]]]);
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertJsonPath('ficha.puede_responder', 'mediator')
            ->assertJsonPath('ficha.destinatario_texto', 'Mercado Libre (mediador)');

        $this->reclamo->update(['acciones' => [], 'responsable_accion' => 'complainant']);
        $this->getJson("/mensajeria/reclamos/{$this->reclamo->id}")->assertJsonPath('ficha.puede_responder', null)
            ->assertJsonPath('ficha.motivo_no_responde', fn ($t) => str_contains($t, 'le toca al comprador'));
    }

    public function test_solo_ver_no_tiene_cuadro_y_la_lectura_vieja_se_relee(): void
    {
        $rol = Rol::create(['nombre' => 'Mira']);
        $rol->permisos()->attach(Permiso::where('codigo', 'mensajeria.ver')->value('id'));
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);

        $this->reclamo->update(['sincronizado_en' => now()->subMinutes(10)]);
        $this->actingAs($usuario)->getJson("/mensajeria/reclamos/{$this->reclamo->id}")
            ->assertJsonPath('ficha.solo_lectura', true)->assertJsonPath('ficha.puede_responder', null)->assertJsonPath('ficha.releer', true);

        $this->mlReclamos[77] = $this->reclamoMl(77, [], [$this->accion('send_message_to_complainant')]);
        $this->postJson("/mensajeria/reclamos/{$this->reclamo->id}/releer")->assertOk()->assertJsonPath('releido', true);
        Http::assertSent(fn (Request $q) => str_ends_with(parse_url($q->url(), PHP_URL_PATH), '/claims/77'));
        $this->assertTrue($this->reclamo->fresh()->sincronizado_en->gt(now()->subMinute()));

        $this->actingAs($usuario)->postJson("/mensajeria/reclamos/{$this->reclamo->id}/responder", ['texto' => 'hola'])->assertForbidden();
    }

    public function test_la_conversacion_avisa_su_reclamo(): void
    {
        $conv = MercadoLibreConversacion::create(['tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => '555000111', 'estado' => 'pendiente']);
        $this->reclamo->update(['ml_conversacion_id' => $conv->id]);

        $this->getJson("/mensajeria/{$conv->id}")->assertOk()->assertJsonPath('conversacion.reclamo_id', $this->reclamo->id);

        $this->reclamo->update(['estado' => 'closed']);
        $this->getJson("/mensajeria/{$conv->id}")->assertJsonPath('conversacion.reclamo_id', null);
    }
}
