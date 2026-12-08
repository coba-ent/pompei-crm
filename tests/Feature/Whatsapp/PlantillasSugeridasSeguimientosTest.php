<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Integraciones\WhatsappPlantilla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 118 (research R4) — las plantillas sugeridas de Seguimientos se proponen como Marketing. */
class PlantillasSugeridasSeguimientosTest extends TestCase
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

    private function fakeMeta(): void
    {
        Http::fake([
            'graph.facebook.com/v23.0/9990001112/uploads*' => Http::response(['id' => 'upload:SESION']),
            'graph.facebook.com/v23.0/upload:SESION' => Http::response(['h' => '4::HANDLE']),
            'graph.facebook.com/v23.0/5556667778/message_templates' => Http::response(['id' => '300', 'status' => 'PENDING', 'category' => 'MARKETING']),
        ]);
    }

    private function plantillaEnviada(): array
    {
        $enviada = null;
        Http::assertSent(function (PeticionHttp $r) use (&$enviada) {
            if (str_ends_with($r->url(), '/message_templates')) {
                $enviada = $r->data();
            }

            return true;
        });

        return $enviada;
    }

    public function test_seguimiento_de_presupuesto_es_marketing_con_pdf(): void
    {
        $this->fakeMeta();

        $this->postJson(route('configuracion.whatsapp.plantillas.crearSugerida', 'seguimiento_presupuesto'))->assertOk()->assertJsonPath('ok', true);

        $p = $this->plantillaEnviada();
        $this->assertSame('crm_seguimiento_presupuesto', $p['name']);
        $this->assertSame('MARKETING', $p['category']);
        $this->assertSame('HEADER', $p['components'][0]['type']);
        $this->assertSame('DOCUMENT', $p['components'][0]['format']);
        $this->assertSame(['Juan', '0001-00001234', '7'], $p['components'][1]['example']['body_text'][0]);
        $this->assertSame('MARKETING', WhatsappPlantilla::sole()->categoria);
    }

    public function test_recordatorio_de_recambio_es_marketing_sin_encabezado_ni_subida(): void
    {
        $this->fakeMeta();

        $this->postJson(route('configuracion.whatsapp.plantillas.crearSugerida', 'recordatorio_recambio'))->assertOk()->assertJsonPath('ok', true);

        Http::assertNotSent(fn (PeticionHttp $r) => str_contains($r->url(), 'uploads') || str_contains($r->url(), 'upload:'));
        $p = $this->plantillaEnviada();
        $this->assertSame('MARKETING', $p['category']);
        $this->assertCount(1, $p['components']);
        $this->assertSame('BODY', $p['components'][0]['type']);
    }

    public function test_los_de_la_spec_117_siguen_siendo_utilidad(): void
    {
        $this->assertSame('UTILITY', UsoPlantilla::EnvioVenta->categoriaSugerida());
        $this->assertSame('UTILITY', UsoPlantilla::EnvioPresupuesto->categoriaSugerida());
    }

    public function test_recambio_rechaza_una_plantilla_con_pdf(): void
    {
        $conPdf = $this->plantilla(['variables' => ['1', '2', '3'], 'cuerpo' => 'Hola {{1}} {{2}} {{3}}']);

        $this->putJson(route('configuracion.whatsapp.usos.asignar', 'recordatorio_recambio'), [
            'plantilla_id' => $conPdf->id,
            'mapa_variables' => UsoPlantilla::RecordatorioRecambio->mapaSugerido(),
        ])->assertStatus(422)->assertJsonValidationErrors('plantilla_id');
    }
}
