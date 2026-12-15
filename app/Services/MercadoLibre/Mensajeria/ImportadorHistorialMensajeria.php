<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Illuminate\Support\Carbon;

/**
 * Trae de ML las preguntas y los mensajes post-venta de los últimos N días (spec 124, R9), para que
 * la bandeja no arranque vacía. Usa exactamente la misma normalización que el webhook
 * (`RecepcionMensajeMercadoLibre`), así que es idempotente por `ml_id` y lo importado queda igual que
 * lo recibido. Nunca marca nada como leído en ML (`mark_as_read=false`).
 */
class ImportadorHistorialMensajeria
{
    private const POR_PAGINA = 50;

    /** Tope de seguridad de páginas de preguntas (50 × 40 = 2000 preguntas). */
    private const MAX_PAGINAS = 40;

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly RecepcionMensajeMercadoLibre $recepcion,
    ) {}

    /**
     * @return array{ok: bool, error?: string, conversaciones_preguntas: int, mensajes_preguntas: int,
     *               conversaciones_post_venta: int, mensajes_post_venta: int, fallidas: int}
     */
    public function importar(int $dias = 30): array
    {
        $resultado = [
            'ok' => true, 'conversaciones_preguntas' => 0, 'mensajes_preguntas' => 0,
            'conversaciones_post_venta' => 0, 'mensajes_post_venta' => 0, 'fallidas' => 0,
        ];

        $sellerId = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');

        if ($sellerId === '') {
            return ['ok' => false, 'error' => 'No hay ninguna cuenta de Mercado Libre conectada.'] + $resultado;
        }

        $corte = now()->subDays(max(1, $dias));

        $antes = MercadoLibreConversacion::where('tipo', 'pregunta')->count();
        [$mensajes, $fallidas] = $this->importarPreguntas($sellerId, $corte);
        $resultado['mensajes_preguntas'] = $mensajes;
        $resultado['conversaciones_preguntas'] = MercadoLibreConversacion::where('tipo', 'pregunta')->count() - $antes;
        $resultado['fallidas'] += $fallidas;

        $antes = MercadoLibreConversacion::where('tipo', 'post_venta')->count();
        [$mensajes, $fallidas] = $this->importarPostVenta($sellerId, $corte);
        $resultado['mensajes_post_venta'] = $mensajes;
        $resultado['conversaciones_post_venta'] = MercadoLibreConversacion::where('tipo', 'post_venta')->count() - $antes;
        $resultado['fallidas'] += $fallidas;

        return $resultado;
    }

    /** @return array{0: int, 1: int} [mensajes nuevos, consultas fallidas] */
    private function importarPreguntas(string $sellerId, Carbon $corte): array
    {
        $nuevos = 0;

        for ($pagina = 0; $pagina < self::MAX_PAGINAS; $pagina++) {
            $respuesta = $this->cliente->obtener('mensajeria_historial_preguntas', '/questions/search', [
                'seller_id' => $sellerId, 'api_version' => 4,
                'sort_fields' => 'date_created', 'sort_types' => 'DESC',
                'limit' => self::POR_PAGINA, 'offset' => $pagina * self::POR_PAGINA,
            ]);

            if ($respuesta->fallo()) {
                return [$nuevos, 1];
            }

            $preguntas = $respuesta->datos['questions'] ?? [];

            foreach ($preguntas as $pregunta) {
                $fecha = isset($pregunta['date_created']) ? Carbon::parse($pregunta['date_created']) : null;

                if ($fecha && $fecha->lt($corte)) {
                    return [$nuevos, 0]; // Vienen ordenadas de la más nueva a la más vieja.
                }

                $nuevos += count($this->recepcion->registrarPregunta($pregunta));
            }

            if (count($preguntas) < self::POR_PAGINA) {
                break;
            }
        }

        return [$nuevos, 0];
    }

    /** @return array{0: int, 1: int} [mensajes nuevos, consultas fallidas] */
    private function importarPostVenta(string $sellerId, Carbon $corte): array
    {
        $nuevos = 0;
        $fallidas = 0;
        $packs = [];

        MercadoLibreOrden::query()
            ->where('fecha_creada', '>=', $corte)
            ->orderBy('fecha_creada')
            ->get(['id', 'ml_order_id', 'ml_pack_id'])
            ->each(function (MercadoLibreOrden $orden) use (&$packs) {
                $packs[$orden->ml_pack_id ?: $orden->ml_order_id] = true;
            });

        foreach (array_keys($packs) as $packId) {
            $packId = (string) $packId;
            $offset = 0;

            do {
                $respuesta = $this->cliente->obtener('mensajeria_historial_post_venta', "/messages/packs/{$packId}/sellers/{$sellerId}", [
                    'tag' => 'post_sale', 'mark_as_read' => 'false',
                    'limit' => self::POR_PAGINA, 'offset' => $offset,
                ]);

                if ($respuesta->fallo()) {
                    $fallidas++;
                    break;
                }

                $mensajes = $respuesta->datos['messages'] ?? [];
                $nuevos += count($this->recepcion->registrarMensajesPost($mensajes, $packId));

                $total = (int) ($respuesta->datos['paging']['total'] ?? 0);
                $offset += self::POR_PAGINA;
            } while (count($mensajes) === self::POR_PAGINA && $offset < $total);
        }

        return [$nuevos, $fallidas];
    }
}
