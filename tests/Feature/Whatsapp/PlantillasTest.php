<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 117 — US3: sincronizar, crear sugeridas y asignar plantilla por uso. */
class PlantillasTest extends TestCase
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

    public function test_sincronizar_recorre_paginas_y_marca_las_que_ya_no_existen(): void
    {
        $vieja = $this->plantilla(['meta_id' => 'ya-no-esta', 'nombre' => 'vieja']);

        Http::fake([
            'graph.facebook.com/v23.0/5556667778/message_templates*' => Http::sequence()
                ->push(['data' => [[
                    'id' => '100', 'name' => 'crm_envio_venta', 'language' => 'es_AR', 'status' => 'APPROVED', 'category' => 'UTILITY',
                    'components' => [['type' => 'HEADER', 'format' => 'DOCUMENT'], ['type' => 'BODY', 'text' => 'Hola {{1}}, N° {{2}} del {{3}} por {{4}}.']],
                ]], 'paging' => ['cursors' => ['after' => 'CUR1'], 'next' => 'https://graph.facebook.com/next']])
                ->push(['data' => [[
                    'id' => '200', 'name' => 'aviso', 'language' => 'es', 'status' => 'REJECTED', 'category' => 'MARKETING',
                    'parameter_format' => 'NAMED', 'rejected_reason' => 'PROMOTIONAL',
                    'components' => [['type' => 'BODY', 'text' => 'Hola {{nombre}} {{nombre}}']],
                ]], 'paging' => ['cursors' => ['after' => 'CUR2']]]),
        ]);

        $this->postJson(route('configuracion.whatsapp.plantillas.sincronizar'))->assertOk()->assertJsonPath('ok', true);

        $venta = WhatsappPlantilla::where('meta_id', '100')->sole();
        $this->assertTrue($venta->conDocumento());
        $this->assertSame(['1', '2', '3', '4'], $venta->variables);
        $aviso = WhatsappPlantilla::where('meta_id', '200')->sole();
        $this->assertSame('named', $aviso->formato_parametros);
        $this->assertSame(['nombre'], $aviso->variables);
        $this->assertSame('PROMOTIONAL', $aviso->motivo_rechazo);
        $this->assertSame(WhatsappPlantilla::ESTADO_ELIMINADA, $vieja->fresh()->estado);

        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'after=CUR1'));
    }

    public function test_crear_sugerida_sube_el_ejemplo_crea_la_plantilla_y_la_asigna(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/9990001112/uploads*' => Http::response(['id' => 'upload:SESION']),
            'graph.facebook.com/v23.0/upload:SESION' => Http::response(['h' => '4::HANDLE']),
            'graph.facebook.com/v23.0/5556667778/message_templates' => Http::response(['id' => '300', 'status' => 'PENDING', 'category' => 'UTILITY']),
        ]);

        $this->postJson(route('configuracion.whatsapp.plantillas.crearSugerida', 'envio_presupuesto'))->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn (PeticionHttp $r) => str_ends_with($r->url(), 'upload:SESION')
            && $r->hasHeader('Authorization', 'OAuth '.self::TOKEN) && $r->hasHeader('file_offset', '0')
            && str_starts_with($r->body(), '%PDF'));
        Http::assertSent(function (PeticionHttp $r) {
            if (! str_ends_with($r->url(), '/message_templates')) {
                return false;
            }

            return $r['name'] === 'crm_envio_presupuesto' && $r['category'] === 'UTILITY' && $r['language'] === 'es_AR'
                && $r['components'][0] === ['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => ['4::HANDLE']]]
                && $r['components'][1]['example']['body_text'][0] === ['Juan', '0001-00001234', '06/12/2026', '$ 125.400,00'];
        });

        $plantilla = WhatsappPlantilla::where('meta_id', '300')->sole();
        $this->assertSame('PENDING', $plantilla->estado);
        $this->assertSame('envio_presupuesto', $plantilla->sugerida_para);
        $uso = WhatsappUsoPlantilla::para(UsoPlantilla::EnvioPresupuesto);
        $this->assertSame($plantilla->id, $uso->plantilla_id);
        $this->assertStringContainsString('aprobada', (string) $uso->motivoNoListo());
    }

    public function test_si_falla_la_subida_indica_crearla_a_mano(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'bad', 'code' => 100]], 400)]);

        $r = $this->postJson(route('configuracion.whatsapp.plantillas.crearSugerida', 'envio_venta'))->assertOk()->assertJsonPath('ok', false);

        $this->assertStringContainsString('a mano en WhatsApp Manager', $r->json('mensaje'));
        $this->assertSame(0, WhatsappPlantilla::count());
    }

    public function test_sugerida_existente_no_se_duplica(): void
    {
        $this->plantilla(['nombre' => 'crm_envio_venta']);
        Http::fake();

        $this->postJson(route('configuracion.whatsapp.plantillas.crearSugerida', 'envio_venta'))->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_asignar_rechaza_plantillas_no_aptas(): void
    {
        $pendiente = $this->plantilla(['estado' => 'PENDING']);
        $sinPdf = $this->plantilla(['tipo_encabezado' => null]);
        $buena = $this->plantilla();
        $url = route('configuracion.whatsapp.usos.asignar', 'envio_venta');

        $this->putJson($url, ['plantilla_id' => $pendiente->id, 'mapa_variables' => UsoPlantilla::EnvioVenta->mapaSugerido()])->assertStatus(422);
        $this->putJson($url, ['plantilla_id' => $sinPdf->id, 'mapa_variables' => UsoPlantilla::EnvioVenta->mapaSugerido()])->assertStatus(422);
        $this->putJson($url, ['plantilla_id' => $buena->id, 'mapa_variables' => ['1' => 'cliente_nombre']])->assertStatus(422)->assertJsonValidationErrors(['mapa_variables.2']);
        $this->putJson($url, ['plantilla_id' => $buena->id, 'mapa_variables' => ['1' => 'inventado', '2' => 'documento_numero', '3' => 'documento_fecha', '4' => 'documento_total']])->assertStatus(422);

        $this->putJson($url, ['plantilla_id' => $buena->id, 'mapa_variables' => UsoPlantilla::EnvioVenta->mapaSugerido()])->assertOk();
        $this->assertTrue(WhatsappUsoPlantilla::para(UsoPlantilla::EnvioVenta)->listo());

        $this->getJson(route('configuracion.whatsapp.usos'))->assertOk()
            ->assertJsonPath('usos.0.uso', 'envio_venta')
            ->assertJsonPath('usos.0.listo', true)
            ->assertJsonPath('usos.0.vista_previa', 'Hola Juan, te enviamos el documento N° 0001-00001234 del 06/12/2026 por $ 125.400,00.');
    }

    public function test_una_plantilla_marketing_se_advierte(): void
    {
        $p = $this->plantilla(['categoria' => 'MARKETING']);
        $this->usoListo(UsoPlantilla::EnvioVenta, $p);

        $this->getJson(route('configuracion.whatsapp.usos'))->assertJsonPath('usos.0.plantilla.es_marketing', true);
    }

    public function test_una_plantilla_asignada_que_se_pausa_bloquea_el_uso(): void
    {
        $p = $this->plantilla(['meta_id' => '555']);
        $this->usoListo(UsoPlantilla::EnvioVenta, $p);
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [[
            'id' => '555', 'name' => $p->nombre, 'language' => 'es_AR', 'status' => 'PAUSED', 'category' => 'UTILITY',
            'components' => [['type' => 'HEADER', 'format' => 'DOCUMENT'], ['type' => 'BODY', 'text' => $p->cuerpo]],
        ]]])]);

        $this->postJson(route('configuracion.whatsapp.plantillas.sincronizar'))->assertOk();

        $this->assertStringContainsString('pausada', (string) WhatsappUsoPlantilla::para(UsoPlantilla::EnvioVenta)->motivoNoListo());
    }
}
