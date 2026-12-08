<?php

namespace App\Enums\Whatsapp;

/**
 * Spec 117 — propósitos para los que el CRM manda plantillas de WhatsApp.
 *
 * Catálogo extensible: el módulo Seguimientos agrega sus casos acá (con sus datos), sin migración.
 */
enum UsoPlantilla: string
{
    case EnvioVenta = 'envio_venta';
    case EnvioPresupuesto = 'envio_presupuesto';
    // Spec 118 — Seguimientos.
    case SeguimientoPresupuesto = 'seguimiento_presupuesto';
    case RecordatorioRecambio = 'recordatorio_recambio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EnvioVenta => 'Envío de Venta',
            self::EnvioPresupuesto => 'Envío de Presupuesto',
            self::SeguimientoPresupuesto => 'Seguimiento de presupuesto',
            self::RecordatorioRecambio => 'Recordatorio de recambio',
        };
    }

    /** @return array<int, DatoPlantilla> */
    public function datos(): array
    {
        return match ($this) {
            self::EnvioVenta, self::EnvioPresupuesto => [
                DatoPlantilla::ClienteNombre,
                DatoPlantilla::DocumentoTipo,
                DatoPlantilla::DocumentoNumero,
                DatoPlantilla::DocumentoFecha,
                DatoPlantilla::DocumentoTotal,
                DatoPlantilla::EmpresaNombre,
                DatoPlantilla::VendedorNombre,
            ],
            self::SeguimientoPresupuesto => [
                DatoPlantilla::ClienteNombre,
                DatoPlantilla::DocumentoNumero,
                DatoPlantilla::DocumentoFecha,
                DatoPlantilla::DocumentoTotal,
                DatoPlantilla::DiasDesdeEmision,
                DatoPlantilla::EmpresaNombre,
                DatoPlantilla::VendedorNombre,
            ],
            self::RecordatorioRecambio => [
                DatoPlantilla::ClienteNombre,
                DatoPlantilla::ProductoNombre,
                DatoPlantilla::FechaUltimaCompra,
                DatoPlantilla::EmpresaNombre,
            ],
        };
    }

    public function admiteDato(string $dato): bool
    {
        foreach ($this->datos() as $d) {
            if ($d->value === $dato) {
                return true;
            }
        }

        return false;
    }

    /** Si la plantilla del uso tiene que llevar un PDF como encabezado. */
    public function requiereDocumento(): bool
    {
        return match ($this) {
            self::EnvioVenta, self::EnvioPresupuesto, self::SeguimientoPresupuesto => true,
            self::RecordatorioRecambio => false,
        };
    }

    /**
     * Spec 118 (research R4) — categoría con la que el CRM propone la plantilla a Meta. Un seguimiento
     * comercial y un recordatorio de recompra son Marketing para Meta: proponerlas como Utilidad
     * termina en rechazo o recategorización.
     */
    public function categoriaSugerida(): string
    {
        return match ($this) {
            self::EnvioVenta, self::EnvioPresupuesto => 'UTILITY',
            self::SeguimientoPresupuesto, self::RecordatorioRecambio => 'MARKETING',
        };
    }

    /** Nombre de la plantilla sugerida que el CRM sabe crear para este uso. */
    public function nombrePlantillaSugerida(): string
    {
        return 'crm_'.$this->value;
    }

    /** Cuerpo de la plantilla sugerida (research R8): texto transaccional, sin nada promocional. */
    public function cuerpoSugerido(): string
    {
        return match ($this) {
            self::EnvioVenta => 'Hola {{1}}, te enviamos el comprobante de tu compra N° {{2}} del {{3}} por un total de {{4}}. Ante cualquier consulta, respondé este mensaje.',
            self::EnvioPresupuesto => 'Hola {{1}}, te enviamos el presupuesto N° {{2}} del {{3}} por un total de {{4}}. Ante cualquier consulta, respondé este mensaje.',
            self::SeguimientoPresupuesto => 'Hola {{1}}, ¿cómo estás? Te escribimos por el presupuesto N° {{2}} que te pasamos hace {{3}} días. ¿Pudiste resolverlo? Cualquier consulta, estamos a tu disposición.',
            self::RecordatorioRecambio => 'Hola {{1}}, ¿cómo estás? Ya pasó un tiempo desde que compraste {{2}} ({{3}}) y es momento de cambiarlo. Si querés coordinar el recambio, respondé este mensaje.',
        };
    }

    /** @return array<string, string> variable → dato, para la plantilla sugerida */
    public function mapaSugerido(): array
    {
        return match ($this) {
            self::EnvioVenta, self::EnvioPresupuesto => [
                '1' => DatoPlantilla::ClienteNombre->value,
                '2' => DatoPlantilla::DocumentoNumero->value,
                '3' => DatoPlantilla::DocumentoFecha->value,
                '4' => DatoPlantilla::DocumentoTotal->value,
            ],
            self::SeguimientoPresupuesto => [
                '1' => DatoPlantilla::ClienteNombre->value,
                '2' => DatoPlantilla::DocumentoNumero->value,
                '3' => DatoPlantilla::DiasDesdeEmision->value,
            ],
            self::RecordatorioRecambio => [
                '1' => DatoPlantilla::ClienteNombre->value,
                '2' => DatoPlantilla::ProductoNombre->value,
                '3' => DatoPlantilla::FechaUltimaCompra->value,
            ],
        };
    }
}
