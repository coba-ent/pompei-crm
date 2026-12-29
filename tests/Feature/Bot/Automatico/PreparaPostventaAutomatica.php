<?php

namespace Tests\Feature\Bot\Automatico;

use App\Jobs\EnviarRespuestaAutomaticaPostventa;
use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreSugerencia as S;
use App\Services\MercadoLibre\Bot\Automatico\RespuestaAutomaticaPostventa;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Bot\PreparaFactura;

/** Post-venta con el interruptor general y los casos prendidos (spec 135). ML y la IA simulados. */
trait PreparaPostventaAutomatica
{
    use PreparaFactura;

    /** @var list<array<string, mixed>> lo que devuelve Mercado Libre al releer el pack */
    protected array $enMl = [];

    /** @var array<string, string> conversation_status del pack */
    protected array $estadoPack = ['status' => 'active'];

    protected int $statusLectura = 200;

    private int $envios = 0;

    protected function prenderPostventa(string ...$casos): void
    {
        $configuracion = MercadoLibreBotConfiguracion::actual();
        $configuracion->cambiarPostventaAutomatica(true, null);
        foreach ($casos as $caso) {
            $configuracion->refresh()->cambiarCasoAutomatico($caso, true, null);
        }
    }

    /** Mercado Libre: relectura del pack (mensajes + estado), subida de adjuntos y envío. */
    protected function simularMl(): void
    {
        Http::fake(['api.mercadolibre.com/messages/*' => function (Request $r) {
            $n = ++$this->envios;

            return match (true) {
                $r->method() === 'GET' => $this->statusLectura === 200
                    ? Http::response(['messages' => $this->enMl, 'conversation_status' => $this->estadoPack + ['path' => '/packs/1/sellers/1']])
                    : Http::response(['message' => 'error'], $this->statusLectura),
                str_contains($r->url(), '/messages/attachments') => Http::response(['id' => "adj-{$n}.pdf"], 201),
                default => Http::response(['id' => "resp-{$n}"], 201),
            };
        }]);
    }

    /** Un mensaje que el negocio escribió desde la app de Mercado Libre (el CRM no lo tiene). */
    protected function contestadoDesdeMl(string $texto = 'Hola, ya la pedimos'): void
    {
        $this->enMl[] = [
            'id' => 'app-'.count($this->enMl), 'from' => ['user_id' => 1], 'to' => ['user_id' => 987], 'text' => $texto,
            'message_date' => ['created' => now()->addSecond()->toIso8601ZuluString('millisecond')],
            'message_resources' => [['id' => '555000111', 'name' => 'packs'], ['id' => '1', 'name' => 'sellers']],
        ];
    }

    protected function correr(S $s): S
    {
        (new EnviarRespuestaAutomaticaPostventa($s->id))->handle(app(RespuestaAutomaticaPostventa::class));

        return $s->fresh();
    }

    /** @return list<Request> mensajes enviados al comprador (sin las subidas de archivos) */
    protected function mensajesEnviados(): array
    {
        return array_values(array_filter($this->escrituras(), fn (Request $r) => ! str_contains($r->url(), '/attachments')));
    }
}
