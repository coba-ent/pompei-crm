<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\RespuestaMercadoLibre;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mercado Libre cierra la mensajería de una venta cuando hay un reclamo abierto o la venta se
 * canceló: el envío devuelve un 403 que el CRM mostraba como "falta de permisos". Se lee
 * `conversation_status` del pack (sin marcar nada como leído) y se guarda el motivo para avisarlo
 * en la conversación y no dejar escribir un mensaje que no va a salir.
 */
class BloqueoConversacionMercadoLibre
{
    /** Cada cuánto se vuelve a preguntar al abrir la conversación: un reclamo puede cerrarse. */
    private const VIGENCIA_MINUTOS = 2;

    /** Motivos conocidos de `conversation_status.substatus`; el resto cae en el texto general. */
    private const MOTIVOS = [
        'blocked_by_claim' => 'hay un reclamo abierto. Respondé desde el reclamo en Mercado Libre (Ventas → Reclamos).',
        'blocked_by_mediation' => 'hay una mediación en curso. Respondé desde Mercado Libre.',
        'blocked_by_cancelled_order' => 'la venta se canceló.',
        'blocked_by_fulfillment' => 'es un envío Full todavía no entregado.',
        'blocked_by_time' => 'pasó el plazo para seguir escribiendo en esta venta.',
    ];

    /** Lo que se ve en la etiqueta de la conversación, en lugar de "Pendiente" (28/12/2026). */
    private const ETIQUETAS = [
        'blocked_by_claim' => 'Reclamo abierto',
        'blocked_by_mediation' => 'En mediación',
        'blocked_by_cancelled_order' => 'Venta cancelada',
        'blocked_by_fulfillment' => 'Full sin entregar',
        'blocked_by_time' => 'Plazo vencido',
    ];

    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /** Sólo las ventas: las preguntas no tienen pack y en las compras ya no se responde. */
    public function aplica(MercadoLibreConversacion $conversacion): bool
    {
        return $conversacion->tipo !== 'pregunta' && ! $conversacion->esCompra() && (string) $conversacion->pack_id_ml !== '';
    }

    /**
     * Lee el pack en Mercado Libre y guarda si está bloqueado. Si la lectura falla, no toca lo
     * guardado: un error de red no puede destrabar ni trabar una conversación.
     */
    public function leer(MercadoLibreConversacion $conversacion): RespuestaMercadoLibre
    {
        $sellerId = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');

        // `mark_as_read=false`: leer el pack no puede marcar como leído lo que Pompei ve en ML.
        $lectura = $this->cliente->obtener('mensajeria_post_venta_pack', "/messages/packs/{$conversacion->pack_id_ml}/sellers/{$sellerId}", [
            'tag' => 'post_sale', 'mark_as_read' => 'false', 'limit' => 1,
        ]);

        if (! $lectura->fallo() && is_array($lectura->datos)) {
            $estado = $lectura->datos['conversation_status'] ?? [];
            $bloqueo = ($estado['status'] ?? null) === 'blocked'
                ? mb_substr((string) ($estado['substatus'] ?? '') ?: 'blocked', 0, 60)
                : null;

            $conversacion->forceFill(['bloqueo_ml' => $bloqueo, 'bloqueo_ml_revisado_en' => now()])->save();
        }

        return $lectura;
    }

    /** Al abrir la conversación: vuelve a preguntar sólo si lo guardado ya no es reciente. */
    public function actualizar(MercadoLibreConversacion $conversacion): void
    {
        if (! $this->aplica($conversacion)) {
            return;
        }

        $revisado = $conversacion->bloqueo_ml_revisado_en;
        if ($revisado && $revisado->gt(now()->subMinutes(self::VIGENCIA_MINUTOS))) {
            return;
        }

        try {
            $this->leer($conversacion);
        } catch (Throwable $e) {
            // Sólo la clase: queda lo último que se sabía.
            Log::warning('[mensajeria-ml] no se pudo leer el estado de la conversación', ['conversacion' => $conversacion->id, 'error' => class_basename($e)]);
        }
    }

    /** El aviso para la persona, o null si se puede escribir. */
    public static function texto(?string $bloqueo): ?string
    {
        if ($bloqueo === null || $bloqueo === '') {
            return null;
        }

        return 'Mercado Libre bloqueó esta conversación: '.(self::MOTIVOS[$bloqueo] ?? 'no deja escribir en esta venta. Revisala desde Mercado Libre.');
    }

    /** La etiqueta corta para la bandeja, o null si se puede escribir. */
    public static function etiqueta(?string $bloqueo): ?string
    {
        if ($bloqueo === null || $bloqueo === '') {
            return null;
        }

        return self::ETIQUETAS[$bloqueo] ?? 'Bloqueada';
    }
}
