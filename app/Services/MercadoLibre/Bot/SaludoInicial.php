<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\Integraciones\MercadoLibreConversacion;

/**
 * El bot saluda sólo en el primer mensaje del negocio en la conversación (pedido del usuario,
 * 28/12/2026). En una charla ya empezada, un "Hola, ¿cómo estás?" en cada respuesta suena a
 * contestador: se saca el saludo del principio y el texto arranca directo.
 */
class SaludoInicial
{
    /** "Hola, ¿cómo estás?", "¡Hola!", "Hola!": lo que abren los textos del bot. */
    private const PATRON = '/^\s*¡?\s*hola\b\s*[!,.]?\s*(¿\s*c[oó]mo\s+est[aá]s\s*\?\s*)?/iu';

    public static function ajustar(MercadoLibreConversacion $conversacion, ?string $texto): ?string
    {
        if ($texto === null || $texto === '' || ! $conversacion->mensajes()->where('origen', 'negocio')->exists()) {
            return $texto;
        }

        return self::sinSaludo($texto);
    }

    public static function sinSaludo(string $texto): string
    {
        $resto = preg_replace(self::PATRON, '', $texto, 1);

        // Si sólo era un saludo, se deja como estaba: no puede quedar vacío.
        if ($resto === null || trim($resto) === '') {
            return $texto;
        }

        return mb_strtoupper(mb_substr($resto, 0, 1)).mb_substr($resto, 1);
    }
}
