<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Seguimientos\RecambioCliente;
use App\Models\Seguimientos\Seguimiento;
use App\Models\User;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Seguimientos\Enviables\RecordatorioRecambioEnviable;
use App\Services\Seguimientos\Enviables\SeguimientoPresupuestoEnviable;
use App\Services\Whatsapp\Documentos\DocumentoEnviable;
use App\Services\Whatsapp\EnviadorDocumentos;
use App\Services\Whatsapp\TelefonosCliente;
use Carbon\Carbon;

/**
 * Spec 118 — manda un seguimiento por WhatsApp, a lo sumo una vez.
 *
 * Orden: ¿sigue vigente? → ¿WhatsApp está listo para este uso? → teléfono → **reclamo atómico**
 * (`programado → enviando`, research R2) → `EnviadorDocumentos` de la spec 117 → resultado. Sin
 * reintento automático: lo que falla queda Fallido con el motivo y se reintenta a mano.
 */
class EnviadorSeguimientos
{
    /** Un `enviando` más viejo que esto se da por interrumpido (no se reenvía). */
    public const MINUTOS_INTERRUMPIDO = 10;

    public function __construct(
        private readonly EnviadorDocumentos $enviador,
        private readonly VerificadorVigencia $verificador,
        private readonly ProgramadorSeguimientos $programador,
        private readonly TelefonosCliente $telefonos,
        private readonly GeneradorPdf $generador,
    ) {}

    /**
     * @return array{resultado: string, mensaje: string}
     *                                                   resultado: enviado | fallido | cancelado | omitido | no_listo | ocupado | no_programado
     */
    public function enviar(Seguimiento $seguimiento, bool $automatico, ?User $usuario = null): array
    {
        $seguimiento->refresh();
        if ($seguimiento->estado !== EstadoSeguimiento::Programado) {
            return ['resultado' => 'no_programado', 'mensaje' => 'El seguimiento ya no está programado.'];
        }

        if ($motivo = $this->verificador->motivoNoVigente($seguimiento)) {
            $this->programador->cancelar($seguimiento, $motivo, $usuario?->id);

            return ['resultado' => 'cancelado', 'mensaje' => 'No se envió: '.$motivo->etiqueta().'.'];
        }

        $documento = $this->documento($seguimiento);
        if ($noListo = $this->enviador->motivoNoListo($documento->uso())) {
            // Queda programado: sale solo cuando se asigne o apruebe la plantilla (US5-3).
            Seguimiento::query()->whereKey($seguimiento->id)->update(['motivo_detalle' => mb_substr($noListo, 0, 500)]);

            return ['resultado' => 'no_listo', 'mensaje' => $noListo];
        }

        $telefono = $seguimiento->telefono ?: $this->telefonoPropuesto($seguimiento);
        if (! $telefono) {
            $this->programador->omitir($seguimiento, MotivoSeguimiento::SinTelefono);

            return ['resultado' => 'omitido', 'mensaje' => MotivoSeguimiento::SinTelefono->etiqueta().'.'];
        }

        $reclamado = Seguimiento::query()
            ->whereKey($seguimiento->id)
            ->where('estado', EstadoSeguimiento::Programado->value)
            ->update([
                'estado' => EstadoSeguimiento::Enviando->value,
                'reclamado_en' => now(),
                'envio_automatico' => $automatico,
                'motivo_detalle' => null,
                'updated_at' => now(),
            ]);
        if ($reclamado !== 1) {
            return ['resultado' => 'ocupado', 'mensaje' => 'Este seguimiento ya se está enviando.'];
        }

        try {
            $r = $this->enviador->enviar($documento, $telefono, false, $usuario, $seguimiento->nombre_saludo);
        } catch (\Throwable $e) {
            report($e);
            $this->cerrarEnvio($seguimiento, EstadoSeguimiento::Fallido, $telefono, null, MotivoSeguimiento::Interrumpido, $e->getMessage());

            return ['resultado' => 'fallido', 'mensaje' => MotivoSeguimiento::Interrumpido->etiqueta().'.'];
        }

        if ($r['ok']) {
            $this->cerrarEnvio($seguimiento, EstadoSeguimiento::Enviado, $telefono, $r['envio']['id'] ?? null);
            $this->programarSiguienteRecambio($seguimiento->refresh());

            return ['resultado' => 'enviado', 'mensaje' => 'Seguimiento enviado — esperando confirmación de entrega.'];
        }

        if ($r['status'] === 409) {
            // Alguien está mandando ese mismo documento a mano en este momento: no salió nada, se
            // devuelve a programado para la próxima corrida.
            Seguimiento::query()->whereKey($seguimiento->id)->update([
                'estado' => EstadoSeguimiento::Programado->value, 'reclamado_en' => null, 'envio_automatico' => null,
            ]);

            return ['resultado' => 'ocupado', 'mensaje' => $r['mensaje']];
        }

        $this->cerrarEnvio($seguimiento, EstadoSeguimiento::Fallido, $telefono, $r['envio']['id'] ?? null, MotivoSeguimiento::ErrorMeta, $r['mensaje']);

        return ['resultado' => 'fallido', 'mensaje' => $r['mensaje']];
    }

    /** Envíos que quedaron a mitad de camino (proceso caído): Fallido, nunca se reenvían solos. */
    public function liberarInterrumpidos(): int
    {
        return Seguimiento::query()
            ->where('estado', EstadoSeguimiento::Enviando->value)
            ->where('reclamado_en', '<', now()->subMinutes(self::MINUTOS_INTERRUMPIDO))
            ->update([
                'estado' => EstadoSeguimiento::Fallido->value,
                'motivo' => MotivoSeguimiento::Interrumpido->value,
                'clave_programado' => null,
                'updated_at' => now(),
            ]);
    }

    public function documento(Seguimiento $seguimiento): DocumentoEnviable
    {
        return $seguimiento->tipo === TipoSeguimiento::Presupuesto
            ? new SeguimientoPresupuestoEnviable($seguimiento->presupuesto, $this->generador)
            : new RecordatorioRecambioEnviable($seguimiento);
    }

    public function telefonoPropuesto(Seguimiento $seguimiento): ?string
    {
        $propuesto = collect($this->telefonos->de($seguimiento->cliente))
            ->first(fn ($t) => $t['e164'] !== null && $t['seguro']);

        return $propuesto['e164'] ?? null;
    }

    private function cerrarEnvio(Seguimiento $s, EstadoSeguimiento $estado, string $telefono, ?int $mensajeId, ?MotivoSeguimiento $motivo = null, ?string $detalle = null): void
    {
        Seguimiento::query()->whereKey($s->id)->update([
            'estado' => $estado->value,
            'telefono' => $telefono,
            'enviado_en' => $estado === EstadoSeguimiento::Enviado ? now() : null,
            'wa_mensaje_id' => $mensajeId,
            'motivo' => $motivo?->value,
            'motivo_detalle' => $detalle !== null ? mb_substr($detalle, 0, 500) : null,
            'clave_programado' => null,
            'updated_at' => now(),
        ]);
    }

    /** FR-025: tras enviar un recordatorio, el siguiente a un intervalo, mientras siga en la lista. */
    private function programarSiguienteRecambio(Seguimiento $enviado): void
    {
        if ($enviado->tipo !== TipoSeguimiento::Recambio || ! ($producto = $enviado->productoRecambio) || ! $producto->activo) {
            return;
        }

        $integrante = RecambioCliente::query()
            ->where('producto_recambio_id', $producto->id)
            ->where('cliente_id', $enviado->cliente_id)
            ->first();
        if (! $integrante || $integrante->excluido) {
            return;
        }

        $proximo = Carbon::now(VentanaEnvio::ZONA)->addMonthsNoOverflow($producto->intervalo_meses);
        $integrante->forceFill(['proxima_fecha' => $proximo->format('Y-m-d')])->save();

        $this->programador->programar(TipoSeguimiento::Recambio, $enviado->origen, VentanaEnvio::fechaDesdeDia($proximo), [
            'cliente_id' => $enviado->cliente_id,
            'producto_recambio_id' => $producto->id,
            'venta_id' => $enviado->venta_id,
            'telefono' => $integrante->telefono,
        ]);
    }
}
