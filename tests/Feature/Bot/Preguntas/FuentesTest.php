<?php

namespace Tests\Feature\Bot\Preguntas;

use App\Models\Proveedor;
use App\Services\MercadoLibre\Bot\Preguntas\Fuente;
use App\Services\MercadoLibre\Bot\Preguntas\FuentesDeLaPregunta;
use App\Services\MercadoLibre\Bot\Preguntas\LectorPublicacion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Spec 128: de dónde puede salir una respuesta y qué no puede salir nunca hacia la IA. */
class FuentesTest extends TestCase
{
    use PreparaPregunta, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPregunta();
        app(\App\Services\MercadoLibre\Bot\Preguntas\DescripcionesPublicadas::class)->fijar([]);
    }

    /** @return list<Fuente> */
    private function armar(string $pregunta, array $leido): array
    {
        return app(FuentesDeLaPregunta::class)->armar('MLA500', $leido, $pregunta);
    }

    private static function deTipo(array $fuentes, string $tipo): array
    {
        return array_values(array_filter($fuentes, fn (Fuente $f) => $f->tipo === $tipo));
    }

    public function test_la_ficha_dice_si_hay_stock_pero_no_cuanto_y_saltea_las_medidas_del_paquete(): void
    {
        $ficha = $this->armar('¿cuánto mide?', $this->leido())[0];

        $this->assertStringContainsString('Ancho: 20 cm', $ficha->contenido);
        $this->assertStringContainsString('Stock: hay stock', $ficha->contenido);
        $this->assertStringContainsString('$ 1.234,50', $ficha->contenido);
        $this->assertStringNotContainsString('37', $ficha->contenido);
        $this->assertStringNotContainsString('99 cm', $ficha->contenido);
    }

    public function test_una_publicacion_pausada_no_tiene_stock(): void
    {
        $this->assertFalse($this->armar('¿hay?', $this->leido(['status' => 'paused']))[0]->hayStock);
    }

    public function test_las_respuestas_viejas_van_con_fecha_sin_el_contestador_automatico_y_respetan_el_corte(): void
    {
        $leido = $this->leido([], [
            self::contestada('¿Trae ruedas?', 'Sí, cuatro', '2026-11-01T12:00:00.000Z'),
            self::contestada('¿Hay?', 'Somos Griferías y Mueblería de Baño', '2026-11-02T12:00:00.000Z'),
            self::contestada('¿Es blanca?', 'Sí', '2026-12-01T12:00:00.000Z'),
        ]);

        $todas = self::deTipo($this->armar('x', $leido), Fuente::ANTERIOR);
        $this->assertSame(['Ya contestado el 01/12/2026', 'Ya contestado el 01/11/2026'], array_map(fn ($f) => $f->titulo, $todas));

        $antes = self::deTipo(app(LectorPublicacion::class)->fuentes($leido, CarbonImmutable::parse('2026-11-15')), Fuente::ANTERIOR);
        $this->assertCount(1, $antes);
    }

    public function test_encuentra_el_parecido_en_otro_color_con_su_link_y_marca_el_que_no_esta_publicado(): void
    {
        $this->producto('Cajonera 4 cajones BL20x30', 3, 'MLA500', 'Cajonera De Baño Blanca');
        $this->producto('Cajonera 4 cajones WE20x30', 8, 'MLA501', 'Cajonera De Baño Negra');
        $this->producto('Cajonera sin publicar WE40', 0);
        $this->producto('Canilla de cocina', 5, 'MLA502', 'Canilla De Cocina');

        $fuentes = $this->armar('¿la tenés en negro?', $this->leido());
        $parecido = self::deTipo($fuentes, Fuente::PARECIDO)[0];

        $this->assertStringContainsString('Cajonera De Baño Negra', $parecido->contenido);
        $this->assertSame('https://articulo.mercadolibre.com.ar/MLA-501', $parecido->url);
        $this->assertStringContainsString('stock 8', $parecido->detalle); // el vendedor ve la cantidad; la IA no
        $this->assertStringNotContainsString('stock 8', $parecido->contenido);
        $this->assertFalse(self::deTipo($fuentes, Fuente::SIN_PUBLICAR)[0]->hayStock);
        $this->assertNotContains('https://articulo.mercadolibre.com.ar/MLA-500', array_map(fn ($f) => $f->url, $fuentes));
    }

    public function test_a_la_ia_no_le_llegan_costos_proveedor_codigo_ni_apodos(): void
    {
        $extra = ['proveedor_id' => Proveedor::factory()->create(['nombre' => 'PROVEEDOR-SECRETO'])->id];
        $this->producto('Cajonera PROVEEDOR-SECRETO COD-INTERNO-1 BL', 3, 'MLA500', 'Cajonera De Baño Blanca', ['codigo' => 'COD-INTERNO-1', 'costo' => 777.77] + $extra);
        $this->producto('Cajonera PROVEEDOR-SECRETO COD-INTERNO-2 WE', 3, 'MLA501', 'Cajonera Negra', ['codigo' => 'COD-INTERNO-2', 'costo' => 777.77] + $extra);

        $this->iaPropone(['resultado' => 'nada'], $this->leido([], [self::contestada('¿Trae ruedas?', 'Sí', '2026-11-01T12:00:00.000Z')]));
        $this->mensaje('¿la tenés en negro?');
        $this->evaluar();

        $pedido = collect(Http::recorded())->map(fn ($par) => $par[0])->first(fn ($r) => str_contains($r->url(), 'ia.test'))->body();
        $this->assertStringContainsString('Cajonera Negra', $pedido);
        foreach (['SECRETO', 'COD-INTERNO', '777', 'APODO-COMPRADOR', '4321'] as $privado) {
            $this->assertStringNotContainsString($privado, $pedido);
        }
    }
}
