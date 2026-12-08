<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoMensaje;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Cliente;
use App\Models\ClienteContacto;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Models\Permiso;
use App\Models\Presupuesto;
use App\Models\Rol;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 117 — US2: enviar el PDF de una Venta o un Presupuesto por WhatsApp. */
class EnvioDocumentoTest extends TestCase
{
    use ConWhatsapp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hacerAdmin();
        $this->activarFuncion();
        $this->configurar();
    }

    private function fakeMetaOk(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => Http::sequence()
                ->push(['messages' => [['id' => 'wamid.ABC', 'message_status' => 'accepted']]])
                ->push(['messages' => [['id' => 'wamid.DEF', 'message_status' => 'accepted']]]),
        ]);
    }

    private function presupuesto(array $cliente = []): Presupuesto
    {
        return Presupuesto::factory()->create([
            'cliente_id' => Cliente::factory()->create($cliente + ['nombre' => 'Ferretería Zapata', 'nombre_pila' => 'Juan', 'telefono_celular' => '011 15 5555-6666', 'telefono' => null])->id,
            'total' => 125400,
            'fecha_emision' => '2026-12-06',
        ]);
    }

    public function test_contexto_trae_telefonos_normalizados_y_vista_previa(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto(['telefono' => '0351 555-6666']);
        ClienteContacto::create(['cliente_id' => $p->cliente_id, 'nombre' => 'Ana', 'apellido' => 'Paz', 'telefono_celular' => '+54 9 223 444 5555']);

        $r = $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))->assertOk();

        $r->assertJsonPath('listo', true)
            ->assertJsonPath('telefono_propuesto', '+5491155556666')
            ->assertJsonPath('telefonos.0.origen', 'Celular del cliente')
            ->assertJsonPath('telefonos.1.e164', '+5493515556666')
            ->assertJsonPath('telefonos.2.e164', '+5492234445555')
            ->assertJsonPath('vista_previa.archivo_nombre', 'Presupuesto-'.$p->id.'.pdf')
            ->assertJsonPath('vista_previa.cuerpo', 'Hola Juan, te enviamos el documento N° '.$p->id.' del 06/12/2026 por $ 125.400,00.')
            ->assertJsonPath('envios_anteriores', []);
    }

    /** Caso real dominante: el teléfono está escrito en el nombre y los campos de teléfono vacíos. */
    public function test_telefono_escrito_en_el_nombre_se_propone_y_no_aparece_en_el_saludo(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto(['nombre' => 'TANIA 1157822317', 'nombre_pila' => null, 'telefono_celular' => null]);

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))->assertOk()
            ->assertJsonPath('telefono_propuesto', '+5491157822317')
            ->assertJsonPath('telefonos.0.origen', 'Teléfono escrito en el nombre')
            ->assertJsonPath('vista_previa.cuerpo', 'Hola Tania, te enviamos el documento N° '.$p->id.' del 06/12/2026 por $ 125.400,00.');
    }

    public function test_enviar_sube_el_pdf_y_manda_la_plantilla_exacta(): void
    {
        $uso = $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        $this->fakeMetaOk();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('envio.estado', 'aceptado');

        Http::assertSentCount(2);
        Http::assertSent(function (PeticionHttp $r) {
            return str_ends_with($r->url(), '/1112223334/media') && $r->isMultipart()
                && collect($r->data())->contains(fn ($parte) => ($parte['name'] ?? null) === 'file' && str_starts_with((string) $parte['contents'], '%PDF'));
        });
        Http::assertSent(function (PeticionHttp $r) use ($uso, $p) {
            if (! str_ends_with($r->url(), '/1112223334/messages')) {
                return false;
            }
            $this->assertSame([
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => '+5491155556666',
                'type' => 'template',
                'template' => [
                    'name' => $uso->plantilla->nombre,
                    'language' => ['code' => 'es_AR'],
                    'components' => [
                        ['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => 'MEDIA123', 'filename' => 'Presupuesto-'.$p->id.'.pdf']]]],
                        ['type' => 'body', 'parameters' => [
                            ['type' => 'text', 'text' => 'Juan'],
                            ['type' => 'text', 'text' => (string) $p->id],
                            ['type' => 'text', 'text' => '06/12/2026'],
                            ['type' => 'text', 'text' => '$ 125.400,00'],
                        ]],
                    ],
                ],
            ], $r->data());

            return true;
        });

        $m = WhatsappMensaje::sole();
        $this->assertSame('wamid.ABC', $m->wamid);
        $this->assertSame(EstadoMensaje::Aceptado, $m->estado);
        $this->assertSame('presupuesto', $m->origen_tipo);
        $this->assertSame($p->id, (int) $m->origen_id);
        $this->assertSame('Presupuesto '.$p->id, $m->origen_etiqueta);
        $this->assertSame($p->cliente_id, $m->cliente_id);
        $this->assertSame(auth()->id(), $m->usuario_id);
        $this->assertStringStartsWith('Hola Juan', $m->cuerpo);
    }

    /** Ventas de mostrador: el vendedor escribe a quién le habla. */
    public function test_nombre_para_el_saludo_escrito_en_el_modal(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto(['nombre' => 'CONSUMIDOR FINAL', 'nombre_pila' => null]);

        $c = $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))->assertOk();
        $this->assertNull($c->json('vista_previa.nombre_saludo'));
        $this->assertStringStartsWith('Hola [[NOMBRE]]', $c->json('vista_previa.cuerpo_con_marca'));
        $this->assertStringStartsWith('Hola cliente', $c->json('vista_previa.cuerpo'));

        $this->fakeMetaOk();
        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '2494015745', 'nombre_saludo' => '  Marta  '])
            ->assertOk();

        $this->assertStringStartsWith('Hola Marta', WhatsappMensaje::sole()->cuerpo);
    }

    public function test_una_venta_tambien_se_envia_con_su_plantilla(): void
    {
        $this->usoListo(UsoPlantilla::EnvioVenta);
        $venta = Venta::factory()->create(['tipo_comprobante' => 'B', 'total' => 1000]);
        $this->fakeMetaOk();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'venta', 'id' => $venta->id]), ['telefono' => '+5491155556666'])
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('Venta '.$venta->nro_comprobante, WhatsappMensaje::sole()->origen_etiqueta);
    }

    public function test_rechazo_de_meta_queda_fallido_con_mensaje_traducido(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => Http::response(['error' => ['message' => 'Message undeliverable', 'code' => 131026]], 400),
        ]);

        $r = $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertOk()->assertJsonPath('ok', false);

        $this->assertStringContainsString('no tiene WhatsApp', $r->json('mensaje'));
        $m = WhatsappMensaje::sole();
        $this->assertSame(EstadoMensaje::Fallido, $m->estado);
        $this->assertSame('131026', $m->error_codigo);
        $this->assertNull($m->wamid);
    }

    public function test_si_meta_no_responde_queda_fallido_y_no_reintenta(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => fn () => throw new ConnectionException('timeout'),
        ]);

        $r = $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertOk()->assertJsonPath('ok', false);

        $this->assertStringContainsString('Meta no respondió', $r->json('mensaje'));
        $this->assertSame('timeout', WhatsappMensaje::sole()->error_codigo);
        Http::assertSentCount(1); // sólo el /media: el /messages tiró la excepción, sin segundo intento
    }

    public function test_doble_envio_simultaneo_se_rechaza_sin_llamar_a_meta(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        Http::fake();
        $candado = Cache::lock('whatsapp:envio:presupuesto:'.$p->id, 60);
        $candado->get();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertStatus(409);

        Http::assertNothingSent();
        $candado->release();
    }

    public function test_telefono_invalido_no_llama_a_meta(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        Http::fake();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '5555 6666'])
            ->assertStatus(422);

        Http::assertNothingSent();
        $this->assertSame(0, WhatsappMensaje::count());
    }

    /** El campo muestra "+54 9" fijo: se escribe sólo código de área + número. */
    public function test_telefono_sin_codigo_de_pais_se_completa_con_54_9(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA123']),
            'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid(), 'message_status' => 'accepted']]]),
        ]);

        foreach (['249 401-5745', '0249 15 401-5745', '+54 9 249 401 5745'] as $escrito) {
            $p = $this->presupuesto();
            $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => $escrito])->assertOk();
            $this->assertSame('+5492494015745', WhatsappMensaje::latest('id')->first()->telefono, $escrito);
        }
    }

    public function test_sin_plantilla_aprobada_no_esta_listo(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto, $this->plantilla(['estado' => 'PAUSED']));
        $p = $this->presupuesto();
        Http::fake();

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))
            ->assertOk()->assertJsonPath('listo', false)
            ->assertJsonPath('url_configuracion', route('configuracion.index').'?tab=whatsapp');
        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])
            ->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_guardar_en_cliente_actualiza_el_celular_solo_si_se_pide(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        $this->fakeMetaOk();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5493515550000'])->assertOk();
        $this->assertSame('011 15 5555-6666', $p->cliente->fresh()->telefono_celular);

        Cache::lock('whatsapp:envio:presupuesto:'.$p->id)->forceRelease();
        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5493515550000', 'guardar_en_cliente' => 1])->assertOk();
        $this->assertSame('+5493515550000', $p->cliente->fresh()->telefono_celular);
    }

    public function test_envios_anteriores_aparecen_en_el_contexto(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        $this->fakeMetaOk();
        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])->assertOk();

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))
            ->assertJsonCount(1, 'envios_anteriores')
            ->assertJsonPath('envios_anteriores.0.telefono', '+5491155556666')
            ->assertJsonPath('envios_anteriores.0.estado', 'aceptado');
    }

    public function test_variable_sin_dato_usa_reemplazo_neutro(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto(['nombre_pila' => null, 'nombre' => '']);

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))
            ->assertJsonPath('vista_previa.cuerpo', 'Hola cliente, te enviamos el documento N° '.$p->id.' del 06/12/2026 por $ 125.400,00.');
    }

    public function test_plantilla_named_manda_parameter_name(): void
    {
        $plantilla = $this->plantilla([
            'formato_parametros' => 'named',
            'cuerpo' => 'Hola {{nombre}}, va el {{numero}}.',
            'variables' => ['nombre', 'numero'],
        ]);
        WhatsappUsoPlantilla::create([
            'uso' => 'envio_presupuesto', 'plantilla_id' => $plantilla->id,
            'mapa_variables' => ['nombre' => 'cliente_nombre', 'numero' => 'documento_numero'],
        ]);
        $p = $this->presupuesto();
        $this->fakeMetaOk();

        $this->postJson(route('whatsapp.documentos.enviar', ['tipo' => 'presupuesto', 'id' => $p->id]), ['telefono' => '+5491155556666'])->assertOk();

        Http::assertSent(fn (PeticionHttp $r) => str_ends_with($r->url(), '/messages')
            && $r['template']['components'][1]['parameters'][0] === ['type' => 'text', 'text' => 'Juan', 'parameter_name' => 'nombre']);
    }

    public function test_permisos_por_tipo_de_documento(): void
    {
        $this->usoListo(UsoPlantilla::EnvioPresupuesto);
        $p = $this->presupuesto();
        $venta = Venta::factory()->create();

        $rol = Rol::create(['nombre' => 'Vendedor', 'es_sistema' => false]);
        $rol->permisos()->attach(Permiso::create(['codigo' => 'ventas.ver', 'descripcion' => 'x', 'modulo' => 'ventas'])->id);
        $usuario = User::factory()->create();
        $usuario->roles()->attach($rol->id);
        $this->actingAs($usuario);

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'venta', 'id' => $venta->id]))->assertOk()
            ->assertJsonMissingPath('url_configuracion');
        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))->assertForbidden();
        $this->getJson('/whatsapp/documentos/compra/'.$venta->id)->assertNotFound();
        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'venta', 'id' => 999999]))->assertNotFound();
    }

    public function test_con_la_funcion_inactiva_no_hay_envio(): void
    {
        $this->activarFuncion(false);
        $p = $this->presupuesto();

        $this->getJson(route('whatsapp.documentos.contexto', ['tipo' => 'presupuesto', 'id' => $p->id]))->assertNotFound();
    }

    public function test_el_menu_de_fila_ofrece_whatsapp_solo_con_la_funcion_activa(): void
    {
        $p = $this->presupuesto();
        $html = view('presupuestos._row_actions', ['presupuesto' => $p])->render();
        $this->assertStringContainsString('js-whatsapp-enviar', $html);

        $this->activarFuncion(false);
        request()->attributes->remove('funcion_avanzada_activa.whatsapp');
        $html = view('presupuestos._row_actions', ['presupuesto' => $p])->render();
        $this->assertStringNotContainsString('js-whatsapp-enviar', $html);
    }
}
