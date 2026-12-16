<?php

namespace Tests\Feature\Bot\Preguntas;

use App\Services\MercadoLibre\Bot\Preguntas\ComprobadorRespuesta;
use App\Services\MercadoLibre\Bot\Preguntas\Fuente;
use App\Services\MercadoLibre\Bot\Preguntas\ResultadoPregunta;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Spec 128 (FR-008): lo que la IA redactó se revisa con reglas, no con otra IA. */
class ComprobadorRespuestaTest extends TestCase
{
    private function revisar(array $propuesta, array $delComprador = []): ResultadoPregunta
    {
        $fuentes = [
            new Fuente(Fuente::PUBLICACION, 'Publicación', "Precio publicado: $ 1.234,50\nAncho: 20 cm\nStock: hay stock", hayStock: true),
            new Fuente(Fuente::ANTERIOR, 'Ya contestado el 01/11/2026', "Preguntaron: ¿Profundidad?\nPompei contestó: 12 cm, hay stock"),
            new Fuente(Fuente::PARECIDO, 'Otro producto publicado', 'Cajonera Negra — sin stock', 'Cajonera Negra — stock 0', false, 'https://articulo.mercadolibre.com.ar/MLA-1'),
            new Fuente(Fuente::SIN_PUBLICAR, 'Sin publicar', 'Cajonera 40 — hay stock', 'Cajonera 40 — stock 2', true),
        ];

        return app(ComprobadorRespuesta::class)->revisar($propuesta + ['resultado' => 'responde', 'sobre' => 'producto', 'confianza' => 0.9], $fuentes, $delComprador);
    }

    private static function cita(string $fuente, string $texto): array
    {
        return [['fuente' => $fuente, 'texto' => $texto]];
    }

    public function test_una_respuesta_respaldada_lleva_saludo_y_cierre(): void
    {
        $r = $this->revisar(['respuesta' => 'Mide 20 cm de ancho.', 'citas' => self::cita('F1', 'Ancho: 20 cm')]);

        $this->assertSame('responde', $r->resultado);
        $this->assertSame('Hola, ¿cómo estás? Mide 20 cm de ancho. ¡Saludos!', $r->texto);
        $this->assertSame('Ancho: 20 cm', $r->fuentes[0]['dato']);
    }

    public static function descartes(): array
    {
        return [
            'número inventado' => ['Mide 25 cm.', 'F1', 'Ancho: 20 cm', [], 'un número no está en las fuentes'],
            'medida sólo de una respuesta vieja' => ['Tiene 12 cm de profundidad.', 'F2', '12 cm', [], 'el número sale sólo de una respuesta vieja'],
            'stock de una respuesta vieja' => ['Sí, tenemos.', 'F2', 'hay stock', ['sobre' => 'stock'], 'stock o precio de una respuesta vieja'],
            'sin publicar' => ['Tenemos otra cajonera.', 'F4', 'Cajonera 40', [], 'usa un producto sin publicar'],
            'calla que no hay' => ['Sí, viene en negro.', 'F3', 'Cajonera Negra', ['sobre' => 'stock'], 'no aclara que no hay stock'],
            'teléfono' => ['Llamanos al 11 4555-1234.', 'F1', 'Ancho: 20 cm', [], 'tiene un dato de contacto'],
            'promesa' => ['Te llega mañana.', 'F1', 'Ancho: 20 cm', [], "promete algo ('manana')"],
            'envío gratis' => ['Tiene envío gratis.', 'F1', 'Ancho: 20 cm', [], "promete algo ('envio gratis')"],
            'acuse de recibo' => ['Recibimos tu consulta.', 'F1', 'Ancho: 20 cm', [], "promete algo ('recibimos tu')"],
            'confianza baja' => ['Mide 20 cm.', 'F1', 'Ancho: 20 cm', ['confianza' => 0.6], 'confianza baja'],
            'vacía' => ['', 'F1', 'Ancho: 20 cm', [], 'vino vacío'],
            'larguísima' => [str_repeat('Es linda. ', 60), 'F1', 'Ancho: 20 cm', [], 'demasiado largo'],
        ];
    }

    #[DataProvider('descartes')]
    public function test_sin_respaldo_no_hay_texto_pero_queda_el_dato(string $respuesta, string $fuente, string $cita, array $extra, string $motivo): void
    {
        $r = $this->revisar($extra + ['respuesta' => $respuesta, 'citas' => self::cita($fuente, $cita)]);

        $this->assertSame(['dato_util', null, 'texto descartado: '.$motivo], [$r->resultado, $r->texto, $r->motivo]);
        $this->assertNotEmpty($r->fuentes);
    }

    public function test_una_cita_que_no_esta_en_la_fuente_no_vale(): void
    {
        foreach ([self::cita('F1', 'Ancho: 2'), self::cita('F9', 'Ancho: 20 cm'), self::cita('F1', ''), ['basura'], []] as $citas) {
            $this->assertSame('nada', $this->revisar(['respuesta' => 'Mide 20 cm.', 'citas' => $citas])->resultado);
        }
    }

    public function test_puede_repetir_el_numero_del_comprador_y_escribir_el_precio_distinto(): void
    {
        $this->assertSame('responde', $this->revisar(['respuesta' => 'No viene de 45 cm, es de 20 cm.', 'citas' => self::cita('F1', 'Ancho: 20 cm')], ['¿viene de 45?'])->resultado);
        $this->assertSame('responde', $this->revisar(['respuesta' => 'Sale $ 1234,50.', 'sobre' => 'precio', 'citas' => self::cita('F1', 'Precio publicado: $ 1.234,50')])->resultado);
    }

    public function test_avisar_que_no_hay_stock_es_una_respuesta_y_muestra_el_link(): void
    {
        $r = $this->revisar(['respuesta' => 'En negro por el momento no hay stock.', 'sobre' => 'stock', 'citas' => self::cita('F3', 'Cajonera Negra — sin stock')]);

        $this->assertSame('responde', $r->resultado);
        $this->assertSame(['Cajonera Negra — stock 0', 'https://articulo.mercadolibre.com.ar/MLA-1'], [$r->fuentes[0]['dato'], $r->fuentes[0]['url']]);
    }
}
