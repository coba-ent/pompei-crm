<?php

namespace App\Services\Whatsapp;

/**
 * Spec 117 (research R12) — errores de Meta en castellano.
 *
 * Sólo los frecuentes; cualquier otro se muestra con el texto de Meta tal cual y su código, para que
 * el usuario (o soporte) pueda buscarlo.
 */
class TraductorErroresWhatsapp
{
    /** Códigos que indican que la conexión en sí dejó de funcionar (token o permisos). */
    public const CODIGOS_CAIDA = [190, 10, 200, 102];

    private const MENSAJES = [
        131026 => 'El número no puede recibir el mensaje: no tiene WhatsApp, o todavía no aceptó las condiciones actuales de WhatsApp.',
        131047 => 'Pasaron más de 24 horas desde el último mensaje del cliente: sólo se puede enviar una plantilla aprobada.',
        131049 => 'Meta no entregó el mensaje para cuidar la experiencia del cliente (recibió muchos mensajes de empresas). Probá más tarde.',
        131042 => 'Hay un problema con el método de pago de la cuenta de WhatsApp Business. Revisalo en el administrador de WhatsApp de Meta.',
        131031 => 'La cuenta de WhatsApp Business está bloqueada o restringida por Meta.',
        131052 => 'Meta no pudo descargar el archivo del mensaje.',
        131053 => 'Meta no pudo procesar el archivo (formato o tamaño no admitido).',
        131056 => 'Se enviaron demasiados mensajes a este mismo número en poco tiempo. Esperá unos minutos.',
        130429 => 'Se superó la cantidad de mensajes por segundo permitida. Probá de nuevo en un momento.',
        131048 => 'Meta limitó los envíos del número porque muchos destinatarios lo marcaron como spam o lo bloquearon.',
        132000 => 'La cantidad de datos enviados no coincide con las variables de la plantilla.',
        132001 => 'La plantilla no existe en Meta en ese idioma, o todavía no está aprobada.',
        132005 => 'El texto final del mensaje es demasiado largo.',
        132007 => 'El contenido viola las políticas de WhatsApp.',
        132012 => 'Un dato enviado no tiene el formato que espera la plantilla.',
        132015 => 'La plantilla está pausada por Meta por baja calidad.',
        132016 => 'La plantilla fue deshabilitada por Meta.',
        133010 => 'El número del negocio no está registrado para la API. Registralo desde Configuración → WhatsApp.',
        133016 => 'Se superó el límite de intentos de registro del número (10 cada 72 horas). Esperá y volvé a intentar.',
        136025 => 'El PIN no es correcto.',
        368 => 'La cuenta fue restringida temporalmente por violar las políticas de Meta.',
        190 => 'El token de acceso venció o fue revocado. Generá uno nuevo del usuario del sistema y cargalo en Configuración → WhatsApp.',
        102 => 'La sesión de Meta no es válida. Revisá el token de acceso.',
        10 => 'El token no tiene permiso para esta operación. Verificá que el usuario del sistema tenga asignada la cuenta de WhatsApp y los permisos whatsapp_business_messaging y whatsapp_business_management.',
        200 => 'El token no tiene permiso para esta operación. Verificá los permisos del usuario del sistema.',
        100 => 'Meta rechazó un parámetro de la solicitud. Revisá los identificadores cargados en Configuración → WhatsApp.',
        80007 => 'Se superó el límite de solicitudes a Meta. Probá más tarde.',
    ];

    public function traducir(?int $codigo, ?string $mensajeMeta = null, ?string $detalle = null): string
    {
        if ($codigo !== null && isset(self::MENSAJES[$codigo])) {
            return self::MENSAJES[$codigo];
        }

        $texto = trim((string) ($detalle ?: $mensajeMeta));
        if ($texto === '') {
            $texto = 'Meta rechazó la solicitud';
        }

        return $codigo !== null ? $texto.' (código '.$codigo.')' : $texto;
    }

    public static function esCaida(?int $codigo, ?int $httpStatus = null): bool
    {
        return $httpStatus === 401 || ($codigo !== null && in_array($codigo, self::CODIGOS_CAIDA, true));
    }
}
