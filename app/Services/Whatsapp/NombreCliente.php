<?php

namespace App\Services\Whatsapp;

use App\Models\Cliente;

/**
 * Spec 117 — el nombre del cliente tal como conviene usarlo en un mensaje, y el teléfono que
 * muchas veces viene pegado al nombre.
 *
 * Hallazgo del relevamiento (06/12/2026): de ~19.800 clientes, ~11.300 tienen el teléfono escrito
 * **dentro del nombre** ("TANIA 1157822317", "solange 11 28504328") —así llegan de Mercado Libre,
 * Tiendanube y de la importación de Contagram— y sólo ~420 lo tienen en los campos de teléfono.
 * Sin esto, el saludo diría "Hola TANIA 1157822317" y el modal no propondría ningún número.
 */
class NombreCliente
{
    /** Un teléfono de 8 a 15 dígitos, con espacios, guiones o puntos entre medio. */
    private const PATRON_TELEFONO = '/\+?\d[\d\s\-\.]{6,}\d/u';

    /** "Juan" para "Hola Juan": nombre de pila si está, si no el nombre sin teléfono. */
    public static function paraSaludo(?Cliente $cliente): ?string
    {
        if (! $cliente) {
            return null;
        }

        $nombre = trim((string) ($cliente->nombre_pila ?: ''));
        if ($nombre === '') {
            $nombre = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace(self::PATRON_TELEFONO, ' ', (string) $cliente->nombre)));
        }

        if ($nombre === '' || self::esGenerico($nombre)) {
            return null;
        }

        // "TANIA" → "Tania": un saludo en mayúsculas sostenidas se lee como un grito.
        if (mb_strtoupper($nombre) === $nombre && preg_match('/\p{L}/u', $nombre)) {
            $nombre = mb_convert_case(mb_strtolower($nombre), MB_CASE_TITLE);
        }

        return $nombre;
    }

    /** Spec 118: un cliente comodín no recibe recordatorios de recambio por compra. */
    public static function esComodin(?Cliente $cliente): bool
    {
        if (! $cliente) {
            return true;
        }
        $nombre = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace(self::PATRON_TELEFONO, ' ', (string) $cliente->nombre)));

        return $nombre === '' || self::esGenerico($nombre);
    }

    /**
     * Clientes "comodín" que no son una persona: "CONSUMIDOR FINAL" (el de mostrador), "NO USAR MAS"
     * (los dos con más ventas de la importación) y "ENVIOS". Saludarlos por ese nombre ("Hola
     * consumidor final") queda mal: se usa el reemplazo genérico del dato.
     */
    public static function esGenerico(string $nombre): bool
    {
        $n = mb_strtolower(trim((string) preg_replace('/[^\p{L}\s]/u', ' ', $nombre)));
        $n = (string) preg_replace('/\s+/u', ' ', strtr($n, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']));

        return in_array($n, ['consumidor final', 'consumidor', 'cf', 'envios', 'envio'], true)
            || str_starts_with($n, 'no usar');
    }

    /** El teléfono escrito dentro del nombre del cliente, tal como está (o null). */
    public static function telefonoEnNombre(?Cliente $cliente): ?string
    {
        if (! $cliente || ! preg_match_all(self::PATRON_TELEFONO, (string) $cliente->nombre, $m)) {
            return null;
        }

        $candidato = trim((string) end($m[0]));
        $digitos = preg_replace('/\D/', '', $candidato);

        return strlen($digitos) >= 8 && strlen($digitos) <= 15 ? $candidato : null;
    }
}
