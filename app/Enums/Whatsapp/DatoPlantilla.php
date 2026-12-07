<?php

namespace App\Enums\Whatsapp;

/**
 * Spec 117 — catálogo cerrado de datos que puede llevar una variable de plantilla.
 *
 * Cada uso (`UsoPlantilla`) declara cuáles admite. Un dato vacío se reemplaza por `reemplazo()`:
 * Meta rechaza un parámetro vacío y un "Hola ," se ve mal.
 */
enum DatoPlantilla: string
{
    case ClienteNombre = 'cliente_nombre';
    case DocumentoTipo = 'documento_tipo';
    case DocumentoNumero = 'documento_numero';
    case DocumentoFecha = 'documento_fecha';
    case DocumentoTotal = 'documento_total';
    case EmpresaNombre = 'empresa_nombre';
    case VendedorNombre = 'vendedor_nombre';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ClienteNombre => 'Nombre del cliente',
            self::DocumentoTipo => 'Tipo de documento (Venta / Presupuesto)',
            self::DocumentoNumero => 'Número del documento',
            self::DocumentoFecha => 'Fecha de emisión',
            self::DocumentoTotal => 'Total',
            self::EmpresaNombre => 'Nombre del negocio',
            self::VendedorNombre => 'Vendedor',
        };
    }

    public function reemplazo(): string
    {
        return match ($this) {
            self::ClienteNombre => 'cliente',
            self::DocumentoTipo => 'documento',
            self::DocumentoNumero => 's/n',
            self::DocumentoFecha => '-',
            self::DocumentoTotal => '-',
            self::EmpresaNombre => 'nuestro negocio',
            self::VendedorNombre => 'nuestro equipo',
        };
    }

    /** Valor de ejemplo para la vista previa de una asignación y para crear plantillas. */
    public function ejemplo(): string
    {
        return match ($this) {
            self::ClienteNombre => 'Juan',
            self::DocumentoTipo => 'Presupuesto',
            self::DocumentoNumero => '0001-00001234',
            self::DocumentoFecha => '06/12/2026',
            self::DocumentoTotal => '$ 125.400,00',
            self::EmpresaNombre => 'Mi Negocio',
            self::VendedorNombre => 'Ana',
        };
    }
}
