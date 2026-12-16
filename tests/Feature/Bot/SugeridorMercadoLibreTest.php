<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreSugerencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Spec 126 (T010): decidir, guardar y nunca enviar. */
class SugeridorMercadoLibreTest extends TestCase
{
    use PreparaFactura, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
    }

    private function vigentes(): array
    {
        return $this->conversacion->sugerencias()->vigentes()->orderBy('id')->pluck('caso')->all();
    }

    public function test_factura_queda_lista_con_el_texto_aprobado_y_no_se_envia_nada(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura A');

        $s = $this->evaluar();

        $this->assertSame(['lista', 'factura', 'automatico'], [$s->estado, $s->caso, $s->modo]);
        $this->assertSame(config('bot_mensajeria.casos.factura.textos.default'), $s->texto_sugerido);
        $this->assertSame(0.001, $s->costo_usd);
        $this->assertSame('modelo/prueba', $s->modelo);
        $this->assertNadaEnviado();
        $this->assertDatabaseCount('ml_respuestas_enviadas', 0);
        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);
    }

    public static function cuandoLlega(): array
    {
        return [
            'en camino' => [[['self_service', 'shipped']], 'lista'],
            'entregado' => [[['self_service', 'delivered']], 'persona'],
            'no entregado' => [[['self_service', 'not_delivered']], 'persona'],
            'estados distintos' => [[['self_service', 'shipped'], ['self_service', 'pending']], 'persona'],
            'ML no responde' => [[null], 'persona'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cuandoLlega')]
    public function test_cuando_llega_usa_el_estado_real_o_va_a_una_persona(array $envios, string $estado): void
    {
        $this->prepararBot($envios);
        $this->mensaje('hola, cuando llega?');

        $s = $this->evaluar();

        $this->assertSame($estado, $s->estado);
        if ($estado === 'lista') {
            $this->assertStringContainsString('figura: en camino', $s->texto_sugerido);
            $this->assertStringNotContainsString('{', $s->texto_sugerido);
        } else {
            $this->assertNull($s->texto_sugerido);
            $this->assertSame('persona', $s->modo);
            $this->assertNotNull($s->aviso);
        }
    }

    public function test_casos_para_una_persona_sin_texto_y_con_aviso(): void
    {
        $this->prepararBot();
        $this->mensaje('voy a hacer la denuncia');
        $s = $this->evaluar();
        $this->assertSame(['persona', null, true], [$s->estado, $s->texto_sugerido, $s->deriva]);
        $this->assertStringContainsString('queja', $s->aviso);
        $this->assertSame(0.0, $s->costo_usd); // lo decidió una regla

        $s->update(['descartada_en' => now()]);
        $this->mensaje('quizas necesite algo', 'comprador', '2026-12-15 16:00');
        $this->assertStringContainsString('no está seguro', $this->evaluar()->aviso);
    }

    public function test_cierre_no_se_muestra_y_deja_vigente_la_factura_sin_contestar(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->evaluar();
        $this->mensaje('gracias', 'comprador', '2026-12-15 10:40');

        $this->assertSame('sin_accion', $this->evaluar()->estado);
        $this->assertSame(['factura'], $this->vigentes());

        $this->mensaje('Ahí te la mando', 'negocio', '2026-12-15 11:00');
        $this->assertSame([], $this->vigentes());
    }

    public function test_otra_decision_sobre_la_misma_tanda_reemplaza_la_anterior_sin_duplicar_la_gestion(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $primera = $this->evaluar();
        $this->mensaje('CUIT 30-1', 'comprador', '2026-12-15 10:03');
        $segunda = $this->evaluar();

        $this->assertNotNull($primera->fresh()->reemplazada_en);
        $this->assertSame(['factura'], $this->vigentes());
        $g = MercadoLibreGestion::sole();
        $this->assertSame("necesito factura\nCUIT 30-1", $g->detalle);
        $this->assertSame($segunda->id, $g->ml_sugerencia_id);
    }

    public function test_dos_pedidos_en_tandas_distintas_quedan_los_dos(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->evaluar();
        $this->mensaje('llegó roto', 'comprador', '2026-12-15 11:00');
        $this->evaluar();

        $this->assertSame(['factura', 'danado'], $this->vigentes());
        $this->assertSame(['factura', 'cambio'], MercadoLibreGestion::orderBy('id')->pluck('tipo')->all());
    }

    /** Caso real del 16/12/2026: la misma respuesta aparecía dos veces. */
    public function test_el_mismo_pedido_en_otra_tanda_deja_una_sola_sugerencia(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $primera = $this->evaluar();
        $this->mensaje('y la factura?', 'comprador', '2026-12-15 11:00');
        $segunda = $this->evaluar();

        $this->assertNotNull($primera->fresh()->reemplazada_en);
        $this->assertSame([$segunda->id], $this->conversacion->sugerencias()->vigentes()->pluck('id')->all());
        $g = MercadoLibreGestion::sole(); // conserva los dos pedidos y sigue a la que se ve
        $this->assertStringContainsString('necesito factura', $g->detalle);
        $this->assertStringContainsString('y la factura?', $g->detalle);
        $this->assertSame($segunda->id, $g->ml_sugerencia_id);
    }

    public function test_falla_de_la_ia_queda_como_error_y_no_borra_lo_anterior(): void
    {
        $this->prepararBot();
        $this->mensaje('necesito factura', 'comprador', '2026-12-15 10:00');
        $this->evaluar();
        $this->iaConContenido('cualquier cosa');
        $this->simularEnvios([['self_service', 'shipped']]);
        $this->mensaje('es urgente', 'comprador', '2026-12-15 10:03');

        $s = $this->evaluar();

        $this->assertSame('error', $s->estado);
        $this->assertStringContainsString('No se pudo generar', $s->error_mensaje);
        $this->assertSame(['factura', null], $this->vigentes());

        $this->evaluar(); // un reintento fallido no acumula errores a la vista
        $this->assertSame(['factura', null], $this->vigentes());
    }

    public function test_tope_de_gasto_del_dia(): void
    {
        $this->prepararBot();
        $m = $this->mensaje('necesito factura');
        $vieja = MercadoLibreSugerencia::create(['ml_mensaje_id' => $m->id, 'estado' => 'lista', 'costo_usd' => 0.5, 'reemplazada_en' => now()]);

        $s = $this->evaluar();
        $this->assertSame('error', $s->estado);
        $this->assertStringContainsString('tope de gasto', $s->error_mensaje);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'ia.test'));

        // 02:59 UTC del 15 todavía es el 14 en Argentina.
        $vieja->forceFill(['created_at' => '2026-12-15 02:59:00'])->save();
        $this->assertSame('lista', $this->evaluar()->estado);
    }

    public function test_los_logs_no_tienen_el_texto_del_comprador_ni_la_clave(): void
    {
        $this->prepararBot();
        config(['bot_mensajeria.ia.api_key' => '']); // el motor lanza una excepción
        $this->mensaje('necesito factura, CUIT 30-71234567-9');
        Log::spy();

        $this->assertSame('error', $this->evaluar()->estado);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m, $c) => ! str_contains($m.json_encode($c), '71234567')
            && ! str_contains($m.json_encode($c), 'clave-de-prueba'));
    }

    // ---- Spec 127: factura adjunta ----

    public function test_con_la_factura_hecha_la_sugiere_adjunta_sin_enviar_nada(): void
    {
        $this->prepararBot();
        $venta = $this->facturar();
        $this->mensaje('me pasás la factura?');

        $s = $this->evaluar();

        $this->assertSame(['lista', 'automatico', null, [$venta->comprobanteFiscal->id]], [$s->estado, $s->modo, $s->aviso, $s->idsAdjuntos()]);
        $this->assertSame(config('bot_mensajeria.casos.factura.textos.con_factura'), $s->texto_sugerido);
        $this->assertSame('abierta', $this->gestionFactura()->estado);
        $this->assertNadaEnviado();
    }

    public function test_si_no_corresponde_va_el_texto_de_siempre_con_el_motivo(): void
    {
        $this->prepararBot();
        $this->facturar(letra: 'B');
        $this->mensaje('necesito factura A');

        $s = $this->evaluar();

        $this->assertSame([config('bot_mensajeria.casos.factura.textos.default'), null], [$s->texto_sugerido, $s->adjuntos]);
        $this->assertSame('La venta tiene factura B y el comprador pide A.', $s->aviso);
    }

    public function test_factura_mal_hecha_va_a_una_persona_sin_texto_y_queda_pendiente(): void
    {
        $this->prepararBot();
        $this->facturar();
        $this->mensaje('la factura está mal, es otro nombre');

        $s = $this->evaluar();

        $this->assertSame(['persona', 'persona', null, null], [$s->estado, $s->modo, $s->texto_sugerido, $s->adjuntos]);
        $this->assertNotNull($this->gestionFactura());
    }

    public function test_otro_caso_no_lleva_factura(): void
    {
        $this->prepararBot();
        $this->facturar();
        $this->mensaje('hola, cuando llega?');

        $this->assertNull($this->evaluar()->adjuntos);
    }

    public function test_la_vuelve_a_pedir_se_ofrece_solo_si_no_se_le_mando(): void
    {
        $this->prepararBot();
        $this->mensaje('me pasás la factura?', fecha: '2026-12-15 10:00');
        $this->contestarCon($this->evaluar(), fecha: '2026-12-15 10:05');
        $venta = $this->facturar();
        $this->mensaje('y la factura?', fecha: '2026-12-15 14:00');

        $s = $this->evaluar();
        $this->assertSame([$venta->comprobanteFiscal->id], $s->idsAdjuntos());

        $this->contestarCon($s, fecha: '2026-12-15 14:10');
        $s->respuesta->update(['adjuntos' => [['comprobante_id' => $venta->comprobanteFiscal->id, 'ml_adjunto_id' => 'x']]]);
        $this->mensaje('la factura?', fecha: '2026-12-15 14:30');
        $this->assertNull($this->evaluar()?->adjuntos);
    }
}
