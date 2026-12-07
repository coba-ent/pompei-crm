<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappOperacionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 117 — US1: conectar el número (credenciales, probar, registrar, webhook). */
class ConfiguracionTest extends TestCase
{
    use ConWhatsapp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hacerAdmin();
        $this->activarFuncion();
    }

    private function datosValidos(array $extra = []): array
    {
        return $extra + [
            'phone_number_id' => '1112223334',
            'waba_id' => '5556667778',
            'app_id' => '9990001112',
            'version_api' => 'v23.0',
            'app_secret' => self::SECRET,
            'access_token' => self::TOKEN,
        ];
    }

    public function test_la_pestania_aparece_con_la_funcion_activa(): void
    {
        $this->get(route('configuracion.index'))->assertOk()->assertSee('id="tab-whatsapp-btn"', false);
    }

    public function test_un_usuario_que_no_es_admin_no_accede(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson(route('configuracion.whatsapp.estado'))->assertForbidden();
        $this->putJson(route('configuracion.whatsapp.guardar'), $this->datosValidos())->assertForbidden();
        $this->postJson(route('configuracion.whatsapp.probar'))->assertForbidden();
        $this->postJson(route('configuracion.whatsapp.historial.data'))->assertForbidden();
    }

    public function test_las_credenciales_se_guardan_cifradas_y_nunca_vuelven_completas(): void
    {
        $this->putJson(route('configuracion.whatsapp.guardar'), $this->datosValidos())->assertOk()->assertJsonPath('ok', true);

        $crudo = DB::table('wa_configuracion')->first();
        $this->assertNotSame(self::TOKEN, $crudo->access_token);
        $this->assertNotSame(self::SECRET, $crudo->app_secret);
        $this->assertSame(self::TOKEN, WhatsappConfiguracion::instancia()->access_token);

        $respuesta = $this->getJson(route('configuracion.whatsapp.estado'))->assertOk();
        $texto = $respuesta->getContent();
        $this->assertStringNotContainsString(self::TOKEN, $texto);
        $this->assertStringNotContainsString(self::SECRET, $texto);
        $respuesta->assertJsonPath('credenciales.access_token_mascara', '****'.substr(self::TOKEN, -4));
        $respuesta->assertJsonPath('credenciales.app_secret_mascara', '****'.substr(self::SECRET, -4));
        $this->assertNotEmpty($respuesta->json('webhook.verify_token'));
    }

    public function test_guardar_con_secretos_vacios_conserva_los_anteriores(): void
    {
        $this->putJson(route('configuracion.whatsapp.guardar'), $this->datosValidos())->assertOk();
        $this->putJson(route('configuracion.whatsapp.guardar'), $this->datosValidos(['app_secret' => '', 'access_token' => '', 'waba_id' => '1234567']))->assertOk();

        $c = WhatsappConfiguracion::instancia();
        $this->assertSame(self::TOKEN, $c->access_token);
        $this->assertSame(self::SECRET, $c->app_secret);
        $this->assertSame('1234567', $c->waba_id);
    }

    public function test_la_primera_vez_exige_token_y_secret(): void
    {
        $this->putJson(route('configuracion.whatsapp.guardar'), $this->datosValidos(['access_token' => '']))->assertStatus(422);
    }

    public function test_probar_conexion_exitosa_marca_conectada_y_guarda_datos_del_numero(): void
    {
        $this->configurar(EstadoConexionWhatsapp::NoConfigurada);
        Http::fake(['graph.facebook.com/*' => Http::response([
            'display_phone_number' => '+54 9 11 5555-6666',
            'verified_name' => 'Pompei Sanitarios',
            'name_status' => 'APPROVED',
            'status' => 'CONNECTED',
            'quality_rating' => 'GREEN',
            'whatsapp_business_manager_messaging_limit' => 'TIER_250',
            'id' => '1112223334',
        ])]);

        $this->postJson(route('configuracion.whatsapp.probar'))->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('estado.estado', 'conectada')
            ->assertJsonPath('estado.nombre_visible', 'Pompei Sanitarios')
            ->assertJsonPath('estado.limite_mensajeria', 'TIER_250');

        Http::assertSent(fn (PeticionHttp $r) => str_starts_with($r->url(), 'https://graph.facebook.com/v23.0/1112223334')
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN));
    }

    public function test_token_revocado_deja_la_integracion_caida_sin_exponer_el_token(): void
    {
        $this->configurar();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => [
            'message' => 'Error validating access token: '.self::TOKEN,
            'type' => 'OAuthException',
            'code' => 190,
        ]], 401)]);

        $r = $this->postJson(route('configuracion.whatsapp.probar'))->assertOk()->assertJsonPath('ok', false);

        $this->assertSame(EstadoConexionWhatsapp::Caida, WhatsappConfiguracion::instancia()->estado);
        $this->assertStringContainsString('token de acceso venció', $r->json('mensaje'));
        $this->assertStringNotContainsString(self::TOKEN, $r->getContent());
        $this->assertStringNotContainsString(self::TOKEN, (string) WhatsappOperacionLog::query()->pluck('mensaje_error')->implode(' '));
    }

    public function test_registrar_numero_envia_el_pin_y_no_lo_guarda(): void
    {
        $this->configurar();
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

        $this->postJson(route('configuracion.whatsapp.registrarNumero'), ['pin' => '654321'])->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn (PeticionHttp $r) => str_ends_with($r->url(), '/1112223334/register')
            && $r['pin'] === '654321' && $r['messaging_product'] === 'whatsapp');

        $log = WhatsappOperacionLog::query()->get()->toJson();
        $this->assertStringNotContainsString('654321', $log);
    }

    public function test_pin_invalido(): void
    {
        $this->configurar();
        $this->postJson(route('configuracion.whatsapp.registrarNumero'), ['pin' => '12a4'])->assertStatus(422);
    }

    public function test_regenerar_cambia_el_verify_token(): void
    {
        $antes = WhatsappConfiguracion::instancia()->verify_token;

        $nuevo = $this->postJson(route('configuracion.whatsapp.regenerarVerifyToken'))->assertOk()->json('verify_token');

        $this->assertNotSame($antes, $nuevo);
        $this->assertSame($nuevo, WhatsappConfiguracion::instancia()->verify_token);
    }
}
