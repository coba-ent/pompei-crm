<?php

namespace Tests\Feature\Bot;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Bot\SugeridorMercadoLibre;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Mensajeria\PreparaMensajeria;

/** Conversación post-venta de prueba con el bot encendido y la IA y Mercado Libre simuladas (spec 126). */
trait PreparaBot
{
    use IaFalsa, PreparaMensajeria;

    protected MercadoLibreConversacion $conversacion;

    private int $secuencia = 0;

    /** @param list<array{0: string, 1: string}> $envios logistic_type y status de cada orden del pack */
    protected function prepararBot(array $envios = [['self_service', 'shipped']], array $titulos = ['Botiquín 60 cm']): void
    {
        $this->prepararMensajeria();
        $this->configurarBot();
        MercadoLibreBotConfiguracion::actual()->update(['activo' => true]);

        foreach ($envios as $i => $e) {
            $orden = $this->crearOrden([
                'ml_order_id' => (string) (700 + $i), 'ml_pack_id' => '555000111',
                'payload' => ['shipping' => ['id' => 4400 + $i]],
            ]);
            $orden->items()->create(['ml_item_id' => 'MLA'.$i, 'titulo' => $titulos[$i] ?? $titulos[0], 'cantidad' => 1, 'precio_unitario' => 100, 'total_linea' => 100]);
        }

        $this->conversacion = MercadoLibreConversacion::create([
            'tipo' => 'post_venta', 'comprador_ml_id' => '987', 'pack_id_ml' => '555000111', 'estado' => 'pendiente',
        ]);

        $this->iaQueResponde([
            'factura' => ['factura', 0.95], 'timbre' => ['entrega', 0.9], 'roto' => ['danado', 0.97],
            'cuelgo' => ['instalacion', 0.9], 'mandaron blanco' => ['equivocado', 0.95],
            'cuando llega' => ['cuando_llega', 0.95], 'quizas' => ['factura', 0.5], 'embalado' => ['embalaje', 0.9],
        ]);
        $this->simularEnvios($envios);
    }

    protected function simularEnvios(array $envios): void
    {
        foreach ($envios as $i => $e) {
            Http::fake(['api.mercadolibre.com/shipments/'.(4400 + $i) => $e === null
                ? Http::response(['message' => 'error'], 404)
                : Http::response(['id' => 4400 + $i, 'logistic_type' => $e[0], 'status' => $e[1]])]);
        }
    }

    protected function mensaje(string $texto, string $origen = 'comprador', ?string $fecha = null): MercadoLibreMensaje
    {
        $n = ++$this->secuencia;

        return MercadoLibreMensaje::create([
            'ml_conversacion_id' => $this->conversacion->id, 'ml_id' => "m{$n}", 'origen' => $origen, 'texto' => $texto,
            'enviado_en' => $fecha ? \Illuminate\Support\Carbon::parse($fecha) : now(),
        ]);
    }

    protected function evaluar(): ?MercadoLibreSugerencia
    {
        return app(SugeridorMercadoLibre::class)->evaluar($this->conversacion->fresh())?->fresh();
    }

    /** El negocio contesta usando la sugerencia, como lo deja EnvioRespuestaMercadoLibre. */
    protected function contestarCon(MercadoLibreSugerencia $s, bool $editada = false, ?string $fecha = null): void
    {
        $texto = $editada ? $s->texto_sugerido.' Saludos.' : $s->texto_sugerido;
        $this->mensaje($texto, 'negocio', $fecha);
        MercadoLibreRespuestaEnviada::create([
            'ml_mensaje_id' => $s->ml_mensaje_id, 'texto_enviado' => $texto, 'usuario_id' => auth()->id(), 'enviado_en' => now(),
            'resultado' => 'exito', 'ml_sugerencia_id' => $s->id, 'sugerencia_editada' => $editada,
        ]);
    }

    /** Nada sale hacia Mercado Libre: sólo lecturas. */
    protected function assertNadaEnviado(): void
    {
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'mercadolibre') && $r->method() !== 'GET');
    }
}
