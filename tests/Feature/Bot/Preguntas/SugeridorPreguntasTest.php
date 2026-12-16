<?php

namespace Tests\Feature\Bot\Preguntas;

use App\Models\Integraciones\MercadoLibreSugerencia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 128: de la pregunta a lo que ve el vendedor, sin enviar nada. */
class SugeridorPreguntasTest extends TestCase
{
    use PreparaPregunta, RefreshDatabase;

    private const CITA = [['fuente' => 'F1', 'texto' => 'Ancho: 20 cm']];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 15:00:00');
        $this->prepararPregunta();
    }

    public function test_si_esta_en_la_publicacion_queda_lista_con_sus_fuentes(): void
    {
        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm de ancho.', 'citas' => self::CITA]);
        $this->mensaje('¿cuánto mide de ancho?');

        $s = $this->evaluar();

        $this->assertSame(['lista', 'pregunta', 'sugerencia'], [$s->estado, $s->caso, $s->modo]);
        $this->assertSame('Hola, ¿cómo estás? Mide 20 cm de ancho. ¡Saludos!', $s->texto_sugerido);
        $this->getJson("/mensajeria/{$this->conversacion->id}")
            ->assertJsonPath('conversacion.sugerencias.0.caso_nombre', 'Respuesta encontrada')
            ->assertJsonPath('conversacion.sugerencias.0.fuentes.0.dato', 'Ancho: 20 cm');
        $this->assertNadaEnviado();
        $this->assertSame('pendiente', $this->conversacion->fresh()->estado);
        $this->assertDatabaseCount('ml_gestiones', 0);
    }

    public function test_con_un_dato_util_no_hay_texto_para_usar(): void
    {
        $this->iaPropone(['resultado' => 'dato_util', 'respuesta' => 'no debería verse', 'citas' => self::CITA]);
        $this->mensaje('¿entra en un hueco?');

        $s = $this->evaluar();

        $this->assertSame(['persona', null, 1], [$s->estado, $s->texto_sugerido, count($s->fuentes)]);
        $this->assertSame('Dato útil', $s->paraPantalla()['caso_nombre']);
    }

    public function test_si_no_encuentra_nada_lo_dice_sin_proponer_un_acuse_de_recibo(): void
    {
        $this->iaPropone(['resultado' => 'nada']);
        $this->mensaje('¿cómo son las correderas?');

        $s = $this->evaluar();

        $this->assertSame(['persona', null, null, 'Sin respuesta'], [$s->estado, $s->texto_sugerido, $s->fuentes, $s->paraPantalla()['caso_nombre']]);
    }

    public function test_riesgo_y_cierre_no_gastan_ia(): void
    {
        $this->reiniciarHttp();
        $this->mensaje('son una estafa');
        $s = $this->evaluar();
        $this->assertSame(['persona', null], [$s->estado, $s->texto_sugerido]);

        $this->mensaje('muchas gracias', 'comprador', '2026-12-15 15:01');
        $this->assertSame('sin_accion', $this->evaluar()->estado);
        Http::assertNothingSent();
    }

    public function test_si_falla_mercado_libre_o_la_ia_queda_en_error_y_se_puede_pedir_de_nuevo(): void
    {
        $this->mensaje('¿cuánto mide?');
        $this->reiniciarHttp();
        Http::fake(['api.mercadolibre.com/*' => Http::response(['message' => 'x'], 404)]);
        $s = $this->evaluar();
        $this->assertSame(['error', 'No se pudo leer la publicación en Mercado Libre.'], [$s->estado, $s->error_mensaje]);

        $this->iaConContenido('esto no es JSON');
        $this->simularPublicacion();
        $this->assertSame('error', $this->evaluar()->estado);

        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm.', 'citas' => self::CITA]);
        $this->postJson("/mensajeria/{$this->conversacion->id}/sugerencia")->assertStatus(202);
        $this->assertSame('lista', MercadoLibreSugerencia::whereNotNull('pedida_por')->sole()->estado);
    }

    public function test_si_la_contestan_mientras_busca_no_aparece_nada(): void
    {
        $this->mensaje('¿cuánto mide?');
        $this->reiniciarHttp();
        $this->simularPublicacion();
        Http::fake(['ia.test/*' => function () {
            $this->mensaje('Mide 20', 'negocio', '2026-12-15 15:00:01');

            return Http::response(['choices' => [['message' => ['content' => json_encode([
                'resultado' => 'responde', 'respuesta' => 'Mide 20 cm.', 'citas' => self::CITA, 'sobre' => 'producto', 'confianza' => 1,
            ])]]]]);
        }]);

        $this->assertSame('sin_accion', $this->evaluar()->estado);
    }

    public function test_la_charla_anterior_va_como_contexto_y_solo_se_contesta_lo_nuevo(): void
    {
        $this->mensaje('¿tiene ruedas?', 'comprador', '2026-12-14 10:00');
        $this->mensaje('Sí, cuatro', 'negocio', '2026-12-14 10:05');
        $this->mensaje('¿y cuánto mide?', 'comprador', '2026-12-15 14:59');
        $this->iaPropone(['resultado' => 'nada']);
        $this->evaluar();

        Http::assertSent(function ($r) {
            [$antes, $nuevas] = explode('PREGUNTA SIN CONTESTAR', $r->data()['messages'][1]['content'] ?? '') + [1 => ''];

            return str_contains($antes, 'Vendedor: Sí, cuatro') && str_contains($nuevas, '¿y cuánto mide?') && ! str_contains($nuevas, 'ruedas');
        });
    }

    public function test_una_pregunta_nueva_reemplaza_la_sugerencia_anterior_sin_contestar(): void
    {
        $this->iaPropone(['resultado' => 'responde', 'respuesta' => 'Mide 20 cm.', 'citas' => self::CITA]);
        $this->mensaje('¿cuánto mide?', 'comprador', '2026-12-15 14:00');
        $primera = $this->evaluar();
        $this->mensaje('¿y es blanca?', 'comprador', '2026-12-15 14:05');
        $segunda = $this->evaluar();

        $this->assertNotNull($primera->fresh()->reemplazada_en);
        $this->assertSame([$segunda->id], $this->conversacion->sugerencias()->vigentes()->pluck('id')->all());
    }
}
