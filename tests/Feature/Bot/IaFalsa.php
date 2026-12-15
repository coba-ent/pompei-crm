<?php

namespace Tests\Feature\Bot;

use Illuminate\Support\Facades\Http;

/** Helpers para simular la IA del bot (spec 125) sin red. */
trait IaFalsa
{
    protected function configurarBot(): void
    {
        config([
            'bot_mensajeria.ia.api_key' => 'clave-de-prueba',
            'bot_mensajeria.ia.base_uri' => 'https://ia.test/api/v1',
            'bot_mensajeria.ia.modelo' => 'modelo/prueba',
            'bot_mensajeria.ia.umbral_confianza' => 0.8,
        ]);
        Http::preventStrayRequests();
    }

    /** La IA responde según la primera palabra clave que aparezca en el pedido. @param array<string, array{0:string,1:float}> $mapa */
    protected function iaQueResponde(array $mapa, array $default = ['otro', 0.9]): void
    {
        $this->reiniciarHttp();
        Http::fake(['ia.test/*' => function ($request) use ($mapa, $default) {
            $contenido = mb_strtolower($request->data()['messages'][1]['content'] ?? '');
            $nuevos = mb_substr($contenido, mb_strpos($contenido, 'mensajes nuevos') ?: 0);
            [$caso, $conf] = $default;
            foreach ($mapa as $clave => $respuesta) {
                if (str_contains($nuevos, mb_strtolower($clave))) {
                    [$caso, $conf] = $respuesta;
                    break;
                }
            }

            return Http::response([
                'choices' => [['message' => ['content' => json_encode(['caso' => $caso, 'confianza' => $conf, 'motivo' => 'test'])]]],
                'usage' => ['cost' => 0.001],
            ]);
        }]);
    }

    protected function iaConContenido(string $contenido, int $status = 200): void
    {
        $this->reiniciarHttp();
        Http::fake(['ia.test/*' => Http::response(['choices' => [['message' => ['content' => $contenido]]], 'usage' => ['cost' => 0.0005]], $status)]);
    }

    /** Http::fake acumula stubs: se arranca de cero para que gane el último. */
    protected function reiniciarHttp(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
    }
}
