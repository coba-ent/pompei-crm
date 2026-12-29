<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Services\MercadoLibre\Bot\EncoladorEvaluaciones;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Vuelve a leer en Mercado Libre las conversaciones de ventas y compras pendientes. Mercado Libre sólo avisa al
 * que RECIBE un mensaje post-venta: lo que el negocio contesta desde su app o su web no genera aviso,
 * y la conversación quedaba Pendiente para siempre (caso real del 15/12/2026). Las preguntas no lo
 * necesitan: su aviso llega también al contestarlas.
 *
 * Nunca marca nada como leído en Mercado Libre. Límite de ML para estas lecturas: 500 por minuto.
 */
class RelectorConversaciones
{
    /** Operación que no deja registro cuando sale bien: se repite todo el día. */
    public const OPERACION = 'mensajeria_relectura';

    /** Entre tandas pedidas por la pantalla, sumando todas las pestañas abiertas (cada una pide cada 10 s). */
    private const PAUSA_SEGUNDOS = 8;

    private const DIAS_PANTALLA = 7;

    private const MAX_PANTALLA = 15;

    private const DIAS_CRON = 30;

    private const MAX_CRON = 100;

    private const TIPOS = ['post_venta', MercadoLibreConversacion::COMPRA];

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly RecepcionMensajeMercadoLibre $recepcion,
        private readonly EncoladorEvaluaciones $bot,
    ) {}

    /** Las pendientes recientes y la que está abierta. Si otra pestaña lo acaba de hacer, no repite. */
    public function desdePantalla(?int $abiertaId = null): int
    {
        $candado = Cache::lock('ml:releer', 120);

        if (! $candado->get()) {
            return 0;
        }

        try {
            if (! Cache::add('ml:releer:pausa', true, self::PAUSA_SEGUNDOS)) {
                return 0;
            }

            $abierta = $abiertaId ? MercadoLibreConversacion::whereKey($abiertaId)->whereIn('tipo', self::TIPOS)->get() : collect();

            return $this->releer($abierta->concat($this->pendientes(self::DIAS_PANTALLA, self::MAX_PANTALLA))->unique('id'));
        } finally {
            $candado->release();
        }
    }

    /** Todas las pendientes del último mes, haya o no alguien mirando la bandeja. */
    public function todas(): int
    {
        return $this->releer($this->pendientes(self::DIAS_CRON, self::MAX_CRON));
    }

    /**
     * Spec 135: justo antes de que el bot mande algo solo, lo que haya escrito el negocio desde la app de Mercado
     * Libre tiene que estar en el CRM. Devuelve false si no se pudo leer: entonces no se manda.
     */
    public function releerUna(MercadoLibreConversacion $conversacion): bool
    {
        $miCuenta = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');

        if ($miCuenta === '' || ! $conversacion->pack_id_ml || $conversacion->esCompra()) {
            return false;
        }

        $r = $this->cliente->obtener(self::OPERACION, "/messages/packs/{$conversacion->pack_id_ml}/sellers/{$miCuenta}", [
            'tag' => 'post_sale', 'mark_as_read' => 'false', 'limit' => 20,
        ]);

        if (! $r->exito) {
            return false;
        }

        $this->bot->encolar($this->recepcion->registrarMensajesPost($r->datos['messages'] ?? [], (string) $conversacion->pack_id_ml));

        return true;
    }

    /** @return Collection<int, MercadoLibreConversacion> */
    private function pendientes(int $dias, int $maximo): Collection
    {
        return MercadoLibreConversacion::pendientes()->whereIn('tipo', self::TIPOS)
            ->where('ultimo_mensaje_en', '>=', now()->subDays($dias))
            ->orderByDesc('ultimo_mensaje_en')->limit($maximo)->get();
    }

    /**
     * @param  Collection<int, MercadoLibreConversacion>  $conversaciones
     * @return int mensajes nuevos
     */
    private function releer(Collection $conversaciones): int
    {
        $miCuenta = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');
        $nuevos = [];

        foreach ($miCuenta === '' ? [] : $conversaciones as $c) {
            if (! $c->pack_id_ml || Cache::has("ml:releer:falla:{$c->id}")) {
                continue;
            }

            // El hilo se pide siempre por su vendedor: en una compra es la otra parte.
            $vendedor = $c->esCompra() ? $c->comprador_ml_id : $miCuenta;
            $r = $this->cliente->obtener(self::OPERACION, "/messages/packs/{$c->pack_id_ml}/sellers/{$vendedor}", [
                'tag' => 'post_sale', 'mark_as_read' => 'false', 'limit' => 20,
            ]);

            if ($r->exito) {
                array_push($nuevos, ...$this->recepcion->registrarMensajesPost($r->datos['messages'] ?? [], (string) $c->pack_id_ml));

                continue;
            }

            // Mercado Libre caído, sin conexión o limitando: se deja para la próxima tanda.
            if ($r->codigoHttp === null || in_array($r->codigoHttp, [401, 429], true) || $r->codigoHttp >= 500) {
                break;
            }

            // Sólo falla ésta (403, 404…): no insistir cada pocos segundos.
            Cache::put("ml:releer:falla:{$c->id}", true, now()->addMinutes(30));
        }

        $this->bot->encolar($nuevos);

        return count($nuevos);
    }
}
