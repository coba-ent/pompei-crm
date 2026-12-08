<?php

namespace App\Services\Whatsapp;

/**
 * Spec 117 (research R9) — lleva un teléfono cargado a mano al formato internacional que pide
 * WhatsApp (`+5491155556666`).
 *
 * Los teléfonos del CRM vienen de la importación de Contagram sin formato: con 0 de larga distancia,
 * con 15, con espacios, guiones o paréntesis. Para Argentina se asume celular (`+54 9`), porque
 * WhatsApp vive en celulares. Cuando no se puede saber con certeza dónde termina el código de área
 * se devuelve una propuesta con `seguro = false` y el modal pide revisarla. El usuario siempre ve el
 * número final antes de enviar.
 */
class NormalizadorTelefono
{
    /** @return array{e164: ?string, seguro: bool} */
    public function normalizar(?string $telefono): array
    {
        $texto = trim((string) $telefono);
        if ($texto === '') {
            return self::nulo();
        }

        $digitos = preg_replace('/\D/', '', $texto);
        if ($digitos === '') {
            return self::nulo();
        }

        $internacional = str_starts_with($texto, '+') || str_starts_with($digitos, '00');
        if (str_starts_with($digitos, '00')) {
            $digitos = substr($digitos, 2);
        }

        if ($internacional) {
            if (str_starts_with($digitos, '54')) {
                return $this->argentino(substr($digitos, 2), true);
            }

            return self::valido('+'.$digitos) ? ['e164' => '+'.$digitos, 'seguro' => true] : self::nulo();
        }

        // Sin "+": "54…" largo se toma como argentino con código de país; si no, nacional.
        if (str_starts_with($digitos, '54') && strlen($digitos) >= 12) {
            return $this->argentino(substr($digitos, 2), true);
        }

        return $this->argentino($digitos, false);
    }

    /**
     * Lo que el usuario escribe al enviar: el campo ya muestra `+54 9` fijo, así que alcanza con el
     * código de área y el número (`249 401-5745`). También acepta el número pegado con 0, 15 o +54.
     * Devuelve null si no se puede saber con certeza a qué número va (por ejemplo, sin código de área).
     */
    public function paraEnvio(?string $telefono): ?string
    {
        $r = $this->normalizar($telefono);

        return $r['seguro'] && self::valido($r['e164']) ? $r['e164'] : null;
    }

    public const AYUDA_ENVIO = 'Escribí el código de área sin 0 y el número sin 15, por ejemplo 249 401-5745 (el +54 9 ya está incluido).';

    public static function valido(?string $e164): bool
    {
        return is_string($e164) && preg_match('/^\+[1-9]\d{7,14}$/', $e164) === 1;
    }

    /** Últimos 10 dígitos: identifican un celular argentino con o sin el 9 / el 54. */
    public static function ultimosDiez(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefono);

        return strlen($digitos) >= 10 ? substr($digitos, -10) : null;
    }

    /** @return array{e164: ?string, seguro: bool} */
    private function argentino(string $nacional, bool $conCodigoPais): array
    {
        // Después del 54 puede venir el 9 de celular (11 dígitos) o no (10).
        if ($conCodigoPais && strlen($nacional) === 11 && str_starts_with($nacional, '9')) {
            $nacional = substr($nacional, 1);
        }

        if (str_starts_with($nacional, '0')) {
            $nacional = substr($nacional, 1);
        }

        if (strlen($nacional) === 10) {
            // "15 5555-6666": el 15 de celular sin código de área. Lo más probable es AMBA, pero
            // es una suposición: se propone y se pide revisar.
            if (! $conCodigoPais && str_starts_with($nacional, '15')) {
                return ['e164' => '+54911'.substr($nacional, 2), 'seguro' => false];
            }

            return ['e164' => '+549'.$nacional, 'seguro' => true];
        }

        if (strlen($nacional) === 12) {
            return $this->sinQuince($nacional);
        }

        return self::nulo();
    }

    /**
     * Área + 15 + número (12 dígitos). El único código de área de 2 dígitos es 11 (AMBA); los demás
     * son de 3 o 4. Si el 15 aparece en un solo lugar posible, se saca con certeza.
     *
     * @return array{e164: ?string, seguro: bool}
     */
    private function sinQuince(string $digitos): array
    {
        $candidatos = [];
        $largosArea = str_starts_with($digitos, '11') ? [2] : [3, 4];

        foreach ($largosArea as $largo) {
            if (substr($digitos, $largo, 2) === '15') {
                $candidatos[] = substr($digitos, 0, $largo).substr($digitos, $largo + 2);
            }
        }

        if ($candidatos === []) {
            return self::nulo();
        }

        return ['e164' => '+549'.$candidatos[0], 'seguro' => count($candidatos) === 1];
    }

    /** @return array{e164: null, seguro: false} */
    private static function nulo(): array
    {
        return ['e164' => null, 'seguro' => false];
    }
}
