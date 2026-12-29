<?php

namespace Tests\Feature\Bot;

use App\Services\MercadoLibre\Bot\ContextoTanda;
use App\Services\MercadoLibre\Bot\Decision;
use App\Services\MercadoLibre\Bot\MotorDecision;
use App\Services\MercadoLibre\Bot\Tanda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** Spec 125 — motor de decisión con la IA simulada (T009, T011). */
class MotorDecisionTest extends TestCase
{
    use IaFalsa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarBot();
        $this->iaQueResponde([
            'factura' => ['factura', 0.95], 'timbre' => ['entrega', 0.9], 'roto' => ['danado', 0.97],
            'cuelgo' => ['instalacion', 0.9], 'mandaron blanco' => ['equivocado', 0.95], 'quizas' => ['cuando_llega', 0.6],
            'cuando sepas' => ['cuando_llega', 0.75], 'raro' => ['factura', 0.75], 'dudoso' => ['equivocado', 0.5],
        ]);
    }

    private function decidir(array $textos, ContextoTanda $ctx = new ContextoTanda(), bool $foto = false): Decision
    {
        return app(MotorDecision::class)->decidir(Tanda::deTextos($textos, $foto), $ctx);
    }

    public function test_los_escenarios_de_la_spec(): void
    {
        $d = $this->decidir(['Necesito factura A, CUIT 30-00000000-0']);
        $this->assertSame(['factura', Decision::AUTOMATICO], [$d->casoDetectado, $d->modo]);
        $this->assertStringContainsString('48 horas', $d->texto);
        $this->assertNotNull($d->accion);
        $this->assertSame(0.001, $d->costoUsd);

        $this->assertStringContainsString('cadetería', $this->decidir(['estoy hasta las 17, no anda el timbre'], new ContextoTanda(envio: 'cadeteria'))->texto);
        $this->assertStringContainsString('Mercado Envíos', $this->decidir(['no anda el timbre'], new ContextoTanda(envio: 'mercado_envios'))->texto);

        $this->assertSame(Decision::PERSONA, $this->decidir(['voy a hacer la denuncia'])->modo);
        $this->assertSame(Decision::NO_CONTESTA, $this->decidir(['gracias, llegó perfecto'])->modo);
        $this->assertSame(Decision::ESPERAR, $this->decidir([], foto: true)->modo);
        $this->assertSame(Decision::PERSONA, $this->decidir(['quizas mañana'])->modo); // confianza 0,6 < 0,8
    }

    public function test_umbral_menor_para_sugerencias_y_mayor_para_automatico(): void
    {
        $this->assertSame(Decision::SUGERENCIA, $this->decidir(['cuando sepas el horario avisame'])->modo); // 0,75 ≥ 0,7
        $this->assertSame(Decision::PERSONA, $this->decidir(['algo raro con la compra'])->modo);           // 0,75 < 0,8
        $d = $this->decidir(['algo dudoso']);                                                             // persona igual
        $this->assertSame(Decision::PERSONA, $d->modo);
        $this->assertTrue($d->deriva);
    }

    public function test_entrega_sin_envio_conocido_pasa_a_persona_pero_queda_detectada(): void
    {
        $d = $this->decidir(['no anda el timbre']);

        $this->assertSame(Decision::PERSONA, $d->modo);
        $this->assertSame('entrega', $d->casoDetectado);
        $this->assertTrue($d->faltaContexto);
    }

    public function test_danado_pide_foto_solo_si_no_la_mando(): void
    {
        $this->assertStringContainsString('una foto', $this->decidir(['llegó roto el vidrio'])->texto);
        $this->assertStringNotContainsString('una foto', $this->decidir(['llegó roto el vidrio'], foto: true)->texto);
    }

    /** Spec 136: dañado por cadetería se cambia; por Mercado Envíos la devolución la inicia el comprador en ML. */
    public function test_danado_segun_el_envio(): void
    {
        $cadeteria = $this->decidir(['llegó roto el vidrio'], new ContextoTanda(envio: 'cadeteria'))->texto;
        $this->assertStringContainsString('cadetería', $cadeteria);
        $this->assertStringContainsString('una foto', $cadeteria);

        $me = $this->decidir(['llegó roto el vidrio'], new ContextoTanda(envio: 'mercado_envios'))->texto;
        $this->assertStringContainsString('Tengo un problema', $me);
        $this->assertStringNotContainsString(config('bot_mensajeria.casos.danado.textos.agregado_sin_foto'), $me);

        $sinEnvio = $this->decidir(['llegó roto el vidrio'])->texto;
        $this->assertStringContainsString('24 horas', $sinEnvio);
    }

    public function test_instalacion_solo_para_botiquin_y_como_sugerencia(): void
    {
        $this->assertSame(Decision::SUGERENCIA, $this->decidir(['¿cómo lo cuelgo?'], new ContextoTanda(botiquin: true))->modo);
        $this->assertSame(Decision::PERSONA, $this->decidir(['¿cómo lo cuelgo?'], new ContextoTanda(botiquin: false))->modo);
    }

    public function test_caso_de_alto_riesgo_va_a_persona_y_deriva(): void
    {
        $d = $this->decidir(['me mandaron blanco y era negro']);

        $this->assertSame(Decision::PERSONA, $d->modo);
        $this->assertTrue($d->deriva);
    }

    public function test_no_repite_un_caso_ya_atendido(): void
    {
        $this->assertSame(Decision::NO_INTERVIENE, $this->decidir(['¿y la factura?'], new ContextoTanda(atendidos: ['factura']))->modo);
    }

    public function test_errores_de_la_ia_van_a_persona_sin_excepcion(): void
    {
        foreach ([['no es json', 200], ['{"caso":"inventado","confianza":0.9}', 200], ['{"caso":"factura","confianza":7}', 200], ['{}', 401], ['{}', 500]] as [$contenido, $status]) {
            $this->iaConContenido($contenido, $status);
            $d = $this->decidir(['necesito factura']);
            $this->assertSame(Decision::PERSONA, $d->modo, $contenido);
            $this->assertNotNull($d->error, $contenido);
        }
    }

    public function test_timeout_de_la_ia_va_a_persona(): void
    {
        $this->reiniciarHttp();
        Http::fake(['ia.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

        $d = $this->decidir(['necesito factura']);

        $this->assertSame(Decision::PERSONA, $d->modo);
        $this->assertNotNull($d->error);
    }

    public function test_sin_clave_no_consulta_y_avisa(): void
    {
        config(['bot_mensajeria.ia.api_key' => '']);

        $this->expectException(RuntimeException::class);
        $this->decidir(['necesito factura']);
    }

    public function test_manda_el_pedido_correcto_y_no_toca_ml_ni_datos(): void
    {
        $antes = collect(['ml_mensajes', 'ml_respuestas_enviadas', 'ventas'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        $this->decidir(['necesito factura'], new ContextoTanda(envio: 'cadeteria'));

        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://ia.test/api/v1/chat/completions')
            && $r->hasHeader('Authorization', 'Bearer clave-de-prueba')
            && $r['model'] === 'modelo/prueba' && $r['temperature'] === 0
            && str_contains($r['messages'][0]['content'], 'factura:'));
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'mercadolibre'));
        foreach ($antes as $tabla => $n) {
            $this->assertSame($n, DB::table($tabla)->count(), $tabla);
        }
    }
}
