<?php

namespace App\Enums\Seguimientos;

/** Spec 118 — por qué un seguimiento se canceló, se omitió o falló. */
enum MotivoSeguimiento: string
{
    case PresupuestoConvertido = 'presupuesto_convertido';
    case PresupuestoRechazado = 'presupuesto_rechazado';
    case PresupuestoAceptado = 'presupuesto_aceptado';
    case PresupuestoEliminado = 'presupuesto_eliminado';
    case ReglaDesactivada = 'regla_desactivada';
    case ProductoSinRecambio = 'producto_sin_recambio';
    case ClienteExcluido = 'cliente_excluido';
    case ClienteNoAcepta = 'cliente_no_acepta';
    case VentaEliminada = 'venta_eliminada';
    case CanceladoUsuario = 'cancelado_usuario';
    case SinTelefono = 'sin_telefono';
    case Interrumpido = 'interrumpido';
    case ErrorMeta = 'error_meta';
    case MarketingRechazado = 'marketing_rechazado';
    case LimiteMarketing = 'limite_marketing';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PresupuestoConvertido => 'El presupuesto pasó a venta',
            self::PresupuestoRechazado => 'El presupuesto se rechazó',
            self::PresupuestoAceptado => 'El presupuesto se aceptó',
            self::PresupuestoEliminado => 'El presupuesto se eliminó',
            self::ReglaDesactivada => 'Regla desactivada',
            self::ProductoSinRecambio => 'El producto ya no tiene recambio',
            self::ClienteExcluido => 'El cliente se quitó de la lista de recambio',
            self::ClienteNoAcepta => 'El cliente está marcado "No enviar seguimientos"',
            self::VentaEliminada => 'Se eliminó la venta que lo originó',
            self::CanceladoUsuario => 'Cancelado por un usuario',
            self::SinTelefono => 'El cliente no tiene un teléfono utilizable',
            self::Interrumpido => 'El envío se interrumpió: no se sabe si llegó a Meta. Revisá antes de reintentar',
            self::ErrorMeta => 'Meta rechazó el envío',
            self::MarketingRechazado => 'El cliente pidió no recibir promociones por WhatsApp',
            self::LimiteMarketing => 'Meta limitó los mensajes de marketing a este cliente: reintentar no antes de 24 h',
        };
    }
}
