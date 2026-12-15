<?php

namespace Tests\Feature\Bot;

use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\ContextoTanda;
use App\Services\MercadoLibre\Bot\Decision;
use App\Services\MercadoLibre\Bot\ReglasSeguridad;
use App\Services\MercadoLibre\Bot\Tanda;
use InvalidArgumentException;
use Tests\TestCase;

/** Spec 125 — catálogo de casos y reglas de seguridad (T005, T007). */
class CatalogoYReglasTest extends TestCase
{
    public function test_el_catalogo_v1_es_valido_y_tiene_los_casos_atendibles(): void
    {
        $c = new CatalogoCasos();

        $this->assertEqualsCanonicalizing(['factura', 'entrega', 'danado', 'cuando_llega', 'instalacion', 'embalaje'], $c->casosAtendibles());
        $this->assertEqualsCanonicalizing(['equivocado', 'cambio_modelo', 'compra_duplicada', 'reclamo'], $c->casosAltoRiesgo());
        $this->assertStringContainsString('menos de 48 horas', $c->caso('factura')['textos']['default']);
    }

    public function test_rechaza_textos_con_telefono_o_link(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CatalogoCasos(['x' => ['modo' => 'automatico', 'textos' => ['default' => 'Llamanos al 11 5555 6666']]]);
    }

    public function test_rechaza_textos_con_url(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CatalogoCasos(['x' => ['modo' => 'sugerencia', 'textos' => ['default' => 'Mirá https://ejemplo.com']]]);
    }

    /** Spec 126 (FR-013): se valida el texto ya armado, con el agregado y el estado de envío. */
    public function test_rechaza_textos_que_armados_superan_los_350_caracteres(): void
    {
        new CatalogoCasos(['x' => ['modo' => 'automatico', 'textos' => ['default' => str_repeat('a', 350)]]]);

        foreach ([
            ['default' => str_repeat('a', 300), 'agregado_sin_foto' => str_repeat('b', 50)],
            ['default' => str_repeat('a', 335).'{estado_envio}'],
        ] as $textos) {
            try {
                new CatalogoCasos(['x' => ['modo' => 'automatico', 'textos' => $textos]]);
                $this->fail('Tenía que rechazar el texto.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('supera el largo', $e->getMessage());
            }
        }
    }

    public function test_gestion_de_cada_caso_y_rechazo_de_una_inexistente(): void
    {
        $c = new CatalogoCasos();
        $this->assertSame(['factura', 'entrega', 'cambio', 'embalaje', null, null], array_map(
            fn ($caso) => $c->gestion($caso), ['factura', 'entrega', 'danado', 'embalaje', 'cuando_llega', 'otro']));

        $this->expectException(InvalidArgumentException::class);
        new CatalogoCasos(['x' => ['modo' => 'persona', 'gestion' => 'inventada']]);
    }

    public function test_variantes_de_texto_segun_contexto(): void
    {
        $c = new CatalogoCasos();
        $tanda = Tanda::deTextos(['hola']);

        $this->assertStringContainsString('cadetería', $c->texto('entrega', new ContextoTanda(envio: 'cadeteria'), $tanda));
        $this->assertStringContainsString('Mercado Envíos', $c->texto('entrega', new ContextoTanda(envio: 'mercado_envios'), $tanda));
        $this->assertNull($c->texto('entrega', new ContextoTanda(), $tanda));

        $this->assertStringContainsString('una foto', $c->texto('danado', new ContextoTanda(), $tanda));
        $this->assertStringNotContainsString('una foto', $c->texto('danado', new ContextoTanda(), Tanda::deTextos(['roto'], foto: true)));
        $this->assertStringNotContainsString('una foto', $c->texto('danado', new ContextoTanda(fotoPrevia: true), $tanda));

        $this->assertNotNull($c->texto('instalacion', new ContextoTanda(botiquin: true), $tanda));
        $this->assertNull($c->texto('instalacion', new ContextoTanda(botiquin: false), $tanda));
    }

    public function test_reglas_de_seguridad(): void
    {
        $r = new ReglasSeguridad();
        $ctx = new ContextoTanda();

        $this->assertSame(Decision::PERSONA, $r->evaluar(Tanda::deTextos(['Voy a hacer la denuncia, son unos estafadores']), $ctx)->modo);
        $this->assertSame(Decision::PERSONA, $r->evaluar(Tanda::deTextos(['La devolución rechazada es un fraude']), $ctx)->modo);
        $this->assertSame(Decision::NO_CONTESTA, $r->evaluar(Tanda::deTextos(['Gracias!!', 'Llegó perfecto 👍']), $ctx)->modo);
        $this->assertSame(Decision::NO_CONTESTA, $r->evaluar(Tanda::deTextos(['Ok genial. Muchas gracias']), $ctx)->modo);
        $this->assertNull($r->evaluar(Tanda::deTextos(['gracias, ¿y la factura?']), $ctx));
        $this->assertNull($r->evaluar(Tanda::deTextos(['Gracias, estoy hasta las 17']), $ctx));
        $this->assertSame(Decision::ESPERAR, $r->evaluar(Tanda::deTextos([], foto: true), $ctx)->modo);
        $this->assertSame(Decision::NO_INTERVIENE, $r->evaluar(Tanda::deTextos(['necesito factura']), new ContextoTanda(humanoReciente: true))->modo);
        $this->assertSame(Decision::NO_INTERVIENE, $r->evaluar(Tanda::deTextos(['necesito factura']), new ContextoTanda(derivada: true))->modo);
    }

    public function test_la_regla_de_riesgo_deriva_la_conversacion(): void
    {
        $d = (new ReglasSeguridad())->evaluar(Tanda::deTextos(['los voy a denunciar']), new ContextoTanda());

        $this->assertTrue($d->deriva);
    }
}
