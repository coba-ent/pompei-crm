<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoMensaje;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Presupuesto;
use App\Models\Venta;
use App\Services\Documentos\GeneradorPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Spec 117 — generador común de PDFs (research R11) y máquina de estados del mensaje (R6). */
class GeneradorPdfYEstadosTest extends TestCase
{
    use ConWhatsapp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hacerAdmin();
    }

    public function test_el_generador_devuelve_el_pdf_y_su_nombre(): void
    {
        $venta = Venta::factory()->create(['tipo_comprobante' => 'B']);
        $presupuesto = Presupuesto::factory()->create();
        $generador = app(GeneradorPdf::class);

        $pdfVenta = $generador->venta($venta);
        $this->assertStringStartsWith('%PDF', $pdfVenta->contenido);
        $this->assertSame('Venta-'.$venta->nro_comprobante.'.pdf', $pdfVenta->nombreArchivo);

        $pdfPresupuesto = $generador->presupuesto($presupuesto);
        $this->assertStringStartsWith('%PDF', $pdfPresupuesto->contenido);
        $this->assertSame('Presupuesto-'.$presupuesto->id.'.pdf', $pdfPresupuesto->nombreArchivo);
    }

    public function test_ver_detalle_sigue_devolviendo_el_pdf_inline(): void
    {
        $venta = Venta::factory()->create(['tipo_comprobante' => 'B']);
        $presupuesto = Presupuesto::factory()->create();

        $r = $this->get(route('ventas.pdf', $venta))->assertOk();
        $this->assertStringContainsString('inline', (string) $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $r = $this->get(route('presupuestos.pdf', $presupuesto))->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    private function mensaje(): WhatsappMensaje
    {
        return WhatsappMensaje::create(['direccion' => 'saliente', 'wamid' => 'w'.uniqid(), 'telefono' => '+5491155556666', 'tipo' => 'template', 'estado' => EstadoMensaje::Aceptado]);
    }

    public function test_orden_normal(): void
    {
        $m = $this->mensaje();
        $this->assertTrue($m->aplicarEstado(EstadoMensaje::Enviado, Carbon::createFromTimestamp(10)));
        $this->assertTrue($m->aplicarEstado(EstadoMensaje::Entregado, Carbon::createFromTimestamp(20)));
        $this->assertTrue($m->aplicarEstado(EstadoMensaje::Leido, Carbon::createFromTimestamp(30)));
        $this->assertSame(EstadoMensaje::Leido, $m->fresh()->estado);
    }

    public function test_desorden_y_duplicado_no_retroceden(): void
    {
        $m = $this->mensaje();
        $this->assertTrue($m->aplicarEstado(EstadoMensaje::Leido, Carbon::createFromTimestamp(30)));
        $this->assertFalse($m->aplicarEstado(EstadoMensaje::Entregado, Carbon::createFromTimestamp(20)));
        $this->assertFalse($m->aplicarEstado(EstadoMensaje::Leido, Carbon::createFromTimestamp(30)));
        $m->refresh();
        $this->assertSame(EstadoMensaje::Leido, $m->estado);
        $this->assertSame(30, $m->entregado_en->timestamp); // leído implica entregado
    }

    public function test_fallido_solo_antes_de_la_entrega(): void
    {
        $a = $this->mensaje();
        $a->aplicarEstado(EstadoMensaje::Enviado);
        $this->assertTrue($a->aplicarEstado(EstadoMensaje::Fallido, null, ['error_codigo' => '131026']));
        $this->assertFalse($a->aplicarEstado(EstadoMensaje::Entregado));
        $this->assertSame(EstadoMensaje::Fallido, $a->fresh()->estado);

        $b = $this->mensaje();
        $b->aplicarEstado(EstadoMensaje::Entregado);
        $this->assertFalse($b->aplicarEstado(EstadoMensaje::Fallido));
        $this->assertSame(EstadoMensaje::Entregado, $b->fresh()->estado);
    }
}
