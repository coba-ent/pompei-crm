<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoAccion;
use App\Models\Integraciones\MercadoLibreReclamoMensaje;
use App\Models\User;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\ZonaEnvio;

/** Spec 134 — lo que muestra la ficha del reclamo (contracts/endpoints-crm.md § show). */
class FichaReclamo
{
    private const DEVOLUCION = [
        'pending' => 'Pendiente', 'label_generated' => 'Etiqueta de devolución generada', 'shipped' => 'En camino a Pompei',
        'delivered' => 'Entregada a Pompei', 'not_delivered' => 'No entregada', 'cancelled' => 'Cancelada',
        'expired' => 'Vencida', 'closed' => 'Cerrada',
    ];

    private const RESOLUCION = [
        'payment_refunded' => 'Se le devolvió el dinero al comprador', 'partial_refunded' => 'Reembolso parcial',
        'item_returned' => 'El producto fue devuelto', 'respondent_timeout' => 'Pompei no respondió a tiempo',
        'timeout' => 'Venció el plazo del comprador', 'worked_out_with_seller' => 'El comprador lo resolvió con Pompei',
        'opened_claim_by_mistake' => 'El comprador lo abrió por error', 'prefered_to_keep_product' => 'El comprador se quedó con el producto',
        'seller_sent_product' => 'Pompei envió el producto', 'already_shipped' => 'El producto estaba en camino',
        'coverage_decision' => 'Mercado Libre aplicó su cobertura', 'return_canceled' => 'El comprador canceló la devolución',
        'return_expired' => 'La devolución venció', 'item_changed' => 'Se hizo el cambio', 'not_delivered' => 'Producto no entregado',
        'product_delivered' => 'Producto entregado', 'seller_explained_functions' => 'Pompei explicó cómo funciona',
        'found_missing_parts' => 'El comprador encontró las partes', 'seller_asked_to_close_claim' => 'Pompei pidió cerrarlo',
    ];

    public function __construct(
        private readonly FacturasDeLaCompra $facturas,
        private readonly AccionesReclamo $acciones,
        private readonly ZonaEnvio $zonas,
    ) {}

    /** @return array<string, mixed> */
    public function armar(MercadoLibreReclamo $r, ?User $usuario, bool $vigente): array
    {
        $r->loadMissing(['orden.items', 'orden.venta', 'conversacion', 'mensajes.enviadoPor', 'accionesHechas.usuario:id,name']);
        $puedeResolver = (bool) $usuario?->can('mensajeria.reclamos.resolver');
        $puedeEnviar = (bool) $usuario?->can('mensajeria.responder');
        $destino = $r->puedeResponder();
        ['facturas' => $facturas, 'aviso' => $aviso] = $puedeEnviar && $destino ? $this->facturas->paraOrden($r->orden) : ['facturas' => [], 'aviso' => null];
        $venta = $r->orden?->venta;

        return [
            'id' => $r->id,
            'ml_claim_id' => (string) $r->ml_claim_id,
            'tipo' => $r->tipo,
            'tipo_texto' => $r->textoTipo(),
            'etapa' => $r->etapa,
            'etapa_texto' => $r->textoEtapa(),
            'abierto' => $r->abierto(),
            'motivo' => $r->textoMotivo(),
            'titulo' => $r->titulo,
            'descripcion' => $r->descripcion,
            'problema' => $r->problema,
            'responsable' => $r->textoResponsable(),
            'espera_a_pompei' => $r->espera_a_pompei,
            'vence_en' => ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->toIso8601String(),
            'vence_texto' => ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->local()->format('d/m/Y H:i'),
            'obligatoria' => (bool) $r->accion_obligatoria,
            'reputacion' => $r->textoReputacion(),
            'afecta_reputacion' => $r->afecta_reputacion === 'affected',
            'con_incentivo' => $r->con_incentivo,
            'devolucion' => $r->devolucion_estado ? (self::DEVOLUCION[$r->devolucion_estado] ?? $r->devolucion_estado) : null,
            'resolucion' => $this->resolucion($r),
            'abierto_texto' => $r->abierto_en?->local()->format('d/m/Y H:i'),
            'comprador' => $r->orden?->comprador_apodo ?: $r->conversacion?->comprador_nickname ?: ($r->comprador_ml_id ?: 'Comprador'),
            'producto' => $r->orden?->items->first()?->titulo,
            'orden_ml' => $r->orden?->ml_order_id ?? ($r->recurso === 'order' ? (string) $r->recurso_id_ml : null),
            'venta' => $venta ? ['id' => $venta->id, 'url' => route('ventas.show', $venta)] : null,
            'conversacion_id' => $r->ml_conversacion_id,
            'url_ml' => $r->urlMercadoLibre(),
            'puede_responder' => $puedeEnviar ? $destino : null,
            'destinatario_texto' => $destino === 'mediator' ? 'Mercado Libre (mediador)' : ($destino ? 'Comprador' : null),
            'motivo_no_responde' => $puedeEnviar ? $r->motivoNoResponde() : null,
            'solo_lectura' => ! $puedeEnviar,
            'mensajes' => $r->mensajes->map(fn (MercadoLibreReclamoMensaje $m) => [
                'id' => $m->id,
                'remitente_rol' => $m->remitente_rol,
                'remitente' => MercadoLibreReclamoMensaje::ROLES[$m->remitente_rol] ?? $m->remitente_rol,
                'destinatario' => MercadoLibreReclamoMensaje::ROLES[$m->destinatario_rol] ?? $m->destinatario_rol,
                'texto' => $m->texto,
                'enviado_en' => $m->enviado_en?->toIso8601String(),
                'enviado_texto' => $m->enviado_en?->local()->format('d/m/Y H:i'),
                'enviado_por' => $m->del_bot ? 'el bot' : $m->enviadoPor?->name,
                'del_bot' => (bool) $m->del_bot,
                'moderado' => in_array($m->estado, ['moderated', 'rejected'], true) || $m->moderacion === 'rejected',
                'adjuntos' => collect($m->adjuntos ?? [])->map(fn ($a) => [
                    'nombre' => $a['original_filename'] ?: $a['filename'],
                    'tipo' => $a['type'] ?? null,
                    'url' => route('mensajeria.reclamos.adjunto', [$r->id, $a['filename']], false),
                ])->values()->all(),
            ])->values()->all(),
            'facturas' => array_map(fn (ComprobanteFiscal $f) => [
                'id' => $f->id,
                'etiqueta' => "Factura {$f->tipo_comprobante} {$f->numero}",
                'url' => route('mensajeria.reclamos.factura', [$r->id, $f->id], false),
            ], $facturas),
            'factura_aviso' => $aviso,
            'releer' => ! $vigente,
            // Spec 136.
            'grupo' => $r->grupo,
            'grupo_texto' => $r->grupo ? config("bot_mensajeria.reclamos.nombres.{$r->grupo}") : null,
            'zona' => $this->zona($r),
            'primer_contacto' => $r->primer_contacto_estado ? [
                'estado' => $r->primer_contacto_estado,
                'en' => $r->primer_contacto_en?->local()->format('d/m/Y H:i'),
                'motivo' => $r->primer_contacto_motivo,
            ] : null,
            'puede_resolver' => $puedeResolver,
            'propuesta' => $puedeResolver ? $this->acciones->propuestas($r) : null,
            'motivos_revision' => $puedeResolver && $this->acciones->disponible($r, 'revision_falla')
                ? collect(AccionesReclamo::MOTIVOS_REVISION)->map(fn ($t, $id) => ['id' => $id, 'texto' => $t,
                    'requiere_foto' => in_array($id, AccionesReclamo::MOTIVOS_CON_FOTO, true)])->values()->all() : [],
            'acciones_hechas' => $r->accionesHechas->map(fn (MercadoLibreReclamoAccion $a) => [
                'accion' => $a->accion,
                'etiqueta' => AccionesReclamo::ETIQUETAS[$a->accion] ?? $a->accion,
                'detalle' => $a->detalle,
                'por' => $a->usuario?->name,
                'en' => $a->created_at?->local()->format('d/m/Y H:i'),
                'resultado' => $a->resultado,
                'error' => $a->error,
            ])->values()->all(),
        ];
    }

    /** @return array{clave: string, texto: ?string}|null */
    private function zona(MercadoLibreReclamo $r): ?array
    {
        try {
            return $this->zonas->de($r->orden);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolucion(MercadoLibreReclamo $r): ?string
    {
        if ($r->abierto() || ! $r->resolucion) {
            return null;
        }

        $motivo = self::RESOLUCION[$r->resolucion['reason'] ?? ''] ?? ($r->resolucion['reason'] ?? 'Cerrado');
        $aFavor = in_array('respondent', (array) ($r->resolucion['benefited'] ?? []), true) ? ' · a favor de Pompei'
            : (in_array('complainant', (array) ($r->resolucion['benefited'] ?? []), true) ? ' · a favor del comprador' : '');

        return $motivo.$aFavor.($r->cerrado_en ? ' ('.$r->cerrado_en->local()->format('d/m/Y').')' : '');
    }
}
