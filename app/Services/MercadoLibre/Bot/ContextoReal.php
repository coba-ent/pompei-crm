<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\MercadoLibre\Mensajeria\ContextoConversacion;
use App\Services\MercadoLibre\Mensajeria\RecepcionMensajeMercadoLibre;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Arma, con los datos del CRM y el envío de Mercado Libre, lo que el motor necesita para
 * decidir la última tanda de una conversación (spec 126, research R2/R3). Corta las tandas
 * igual que el laboratorio (`ArmadorDeTandas`).
 */
class ContextoReal
{
    private const LOGISTICA_CADETERIA = ['self_service'];

    private const LOGISTICA_MERCADO_ENVIOS = ['drop_off', 'xd_drop_off', 'cross_docking', 'fulfillment'];

    /** Estados que se le pueden informar al comprador; los demás los ve una persona (R4). */
    private const ESTADOS_INFORMABLES = [
        'pending' => 'en preparación', 'handling' => 'en preparación',
        'ready_to_ship' => 'listo para despachar', 'shipped' => 'en camino',
    ];

    public function __construct(
        private readonly ArmadorDeTandas $armador,
        private readonly ContextoConversacion $contexto,
    ) {}

    /**
     * @param  bool  $aMano  pedida por una persona: no aplican "persona reciente", "ya atendido" ni "derivada"
     * @return array{tanda: Tanda, contexto: ContextoTanda, estado_envio: ?string, mensaje_ids: list<int>}|null
     *   null si lo último no es del comprador (no hay nada que decidir)
     */
    public function armar(MercadoLibreConversacion $conversacion, bool $aMano = false): ?array
    {
        $mensajes = $conversacion->mensajes()->reorder('enviado_en')->orderBy('id')->get();

        if ($mensajes->last()?->origen !== 'comprador') {
            return null;
        }

        $tandas = $this->armador->armar($mensajes->map(fn (MercadoLibreMensaje $m) => $this->mensaje($m))->all());
        $ultima = end($tandas);
        $tanda = $ultima['tanda'];
        $envios = $this->contexto->envios($conversacion)['envios'] ?? [];

        return [
            'tanda' => $tanda,
            'contexto' => new ContextoTanda(
                previos: $ultima['previos'],
                envio: $this->tipoEnvio($envios),
                botiquin: $this->botiquin($conversacion),
                fotoPrevia: $ultima['foto_previa'],
                humanoReciente: ! $aMano && $this->humanoReciente($conversacion, $mensajes, $tanda),
                atendidos: $aMano ? [] : $this->atendidos($conversacion),
                derivada: ! $aMano && $this->derivada($conversacion),
            ),
            'estado_envio' => $this->estadoEnvio($envios),
            // La última tanda son los últimos N mensajes: no hay ninguno del negocio después.
            'mensaje_ids' => $mensajes->take(-count($tanda->mensajes))->pluck('id')->values()->all(),
        ];
    }

    private function mensaje(MercadoLibreMensaje $m): MensajeTanda
    {
        $leyenda = trim(RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO);
        $texto = (string) $m->texto;

        return new MensajeTanda(
            $m->origen,
            trim(str_replace($leyenda, '', $texto)),
            str_contains($texto, $leyenda),
            $m->enviado_en?->toImmutable(),
        );
    }

    /**
     * Mensaje del negocio en las últimas horas que no haya salido de una sugerencia sin cambios
     * (FR-005): si no, contestar con el bot lo callaría por un día.
     */
    private function humanoReciente(MercadoLibreConversacion $conversacion, Collection $mensajes, Tanda $tanda): bool
    {
        $desde = $tanda->inicio()?->subHours((int) config('bot_mensajeria.ventana_humano_horas', 24));
        $recientes = $mensajes->filter(fn ($m) => $m->origen === 'negocio' && $desde && $m->enviado_en?->gte($desde));

        if ($recientes->isEmpty()) {
            return false;
        }

        $delBot = MercadoLibreRespuestaEnviada::query()
            ->where('resultado', 'exito')
            ->where('sugerencia_editada', false)
            ->whereHas('mensaje', fn ($q) => $q->where('ml_conversacion_id', $conversacion->id))
            ->pluck('texto_enviado')
            ->map(fn ($t) => Str::squish((string) $t))
            ->all();

        // mensaje() le saca la leyenda del adjunto: una factura mandada desde la sugerencia la lleva.
        return $recientes->contains(fn ($m) => ! in_array(Str::squish($this->mensaje($m)->texto), $delBot, true));
    }

    /** @return list<string> */
    private function atendidos(MercadoLibreConversacion $conversacion): array
    {
        return MercadoLibreSugerencia::where('ml_conversacion_id', $conversacion->id)
            ->whereNotNull('caso')->whereHas('respuesta')
            ->distinct()->pluck('caso')->all();
    }

    private function derivada(MercadoLibreConversacion $conversacion): bool
    {
        return MercadoLibreSugerencia::where('ml_conversacion_id', $conversacion->id)
            ->where('deriva', true)->whereNull('descartada_en')->exists();
    }

    /** true sólo si todos los productos de la compra son botiquines; null si no hay datos. */
    private function botiquin(MercadoLibreConversacion $conversacion): ?bool
    {
        $titulos = $conversacion->ordenesDelPack()->load('items')->flatMap->items->pluck('titulo')->filter();

        return $titulos->isEmpty() ? null
            : $titulos->every(fn ($t) => str_contains(ReglasSeguridad::normalizar((string) $t), 'botiqu'));
    }

    /** @param list<array<string, mixed>> $envios */
    private function tipoEnvio(array $envios): ?string
    {
        $tipos = array_unique(array_map(fn ($e) => match (true) {
            in_array($e['logistica_ml'] ?? null, self::LOGISTICA_CADETERIA, true) => 'cadeteria',
            in_array($e['logistica_ml'] ?? null, self::LOGISTICA_MERCADO_ENVIOS, true) => 'mercado_envios',
            default => null,
        }, $envios));

        return count($tipos) === 1 ? reset($tipos) : null;
    }

    /** @param list<array<string, mixed>> $envios */
    private function estadoEnvio(array $envios): ?string
    {
        $estados = array_unique(array_map(fn ($e) => self::ESTADOS_INFORMABLES[$e['estado_ml'] ?? ''] ?? null, $envios));

        return count($estados) === 1 ? reset($estados) : null;
    }
}
