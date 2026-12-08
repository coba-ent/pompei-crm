<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use Carbon\Carbon;

/** Spec 118 — un seguimiento tal como lo ven la pantalla y el presupuesto (fechas en hora AR). */
class PresentadorSeguimiento
{
    public function __construct(private readonly VentanaEnvio $ventana) {}

    public function json(Seguimiento $s): array
    {
        $visible = $s->estadoVisible();
        $saleEl = null;
        if ($s->estado === EstadoSeguimiento::Programado) {
            $base = $s->programado_para->lessThan(now()) ? now() : $s->programado_para;
            $apertura = $this->ventana->proximaApertura($base);
            if ($apertura->greaterThan($s->programado_para->copy()->addMinute())) {
                $saleEl = self::fecha($apertura);
            }
        }

        return [
            'id' => $s->id,
            'tipo' => $s->tipo->value,
            'tipo_etiqueta' => $s->tipo->etiqueta(),
            'estado' => $s->estado->value,
            'estado_visible' => $visible['clave'],
            'estado_etiqueta' => $visible['etiqueta'],
            'estado_badge' => $visible['badge'],
            'origen' => $s->origen->value,
            'origen_etiqueta' => $s->origen->etiqueta(),
            'cliente_id' => $s->cliente_id,
            'cliente' => $s->cliente?->nombre,
            'referencia' => $s->referencia(),
            'referencia_url' => $s->tipo === TipoSeguimiento::Presupuesto && $s->presupuesto_id ? route('presupuestos.show', $s->presupuesto_id) : null,
            'telefono' => $s->telefono,
            'programado_para' => self::fecha($s->programado_para),
            'programado_para_iso' => $s->programado_para?->copy()->setTimezone(VentanaEnvio::ZONA)->format('Y-m-d\TH:i'),
            'sale_el' => $saleEl,
            'enviado_en' => self::fecha($s->enviado_en),
            'motivo' => $s->motivo?->etiqueta(),
            'motivo_detalle' => $s->motivo_detalle,
            'error_meta' => $s->mensaje?->error_mensaje,
            'respuesta' => $s->respuesta?->cuerpo,
            'respondido_en' => self::fecha($s->respondido_en),
            'creado_por' => $s->creadoPor?->name ?? 'Sistema',
            'reintento_de_id' => $s->reintento_de_id,
            'puede_cancelar' => $s->estado === EstadoSeguimiento::Programado,
            'puede_reintentar' => in_array($s->estado, [EstadoSeguimiento::Fallido, EstadoSeguimiento::Omitido], true)
                || ($s->estado === EstadoSeguimiento::Enviado && $visible['clave'] === 'fallido'),
            'cliente_no_enviar' => (bool) $s->cliente?->no_enviar_seguimientos,
        ];
    }

    public static function fecha(?Carbon $fecha): ?string
    {
        return $fecha?->copy()->setTimezone(VentanaEnvio::ZONA)->format('d/m/Y H:i');
    }
}
