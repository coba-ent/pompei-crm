<?php

namespace App\Services\Whatsapp;

use App\Models\Cliente;

/**
 * Spec 117 (FR-014) — teléfonos conocidos de un cliente, en orden de preferencia para WhatsApp:
 * celular, teléfono, los fiscales y después los de sus personas de contacto. Sin repetidos.
 */
class TelefonosCliente
{
    public function __construct(private readonly NormalizadorTelefono $normalizador) {}

    /** @return array<int, array{origen: string, valor_original: string, e164: ?string, seguro: bool}> */
    public function de(?Cliente $cliente): array
    {
        if (! $cliente) {
            return [];
        }

        $candidatos = [
            ['Celular del cliente', $cliente->telefono_celular],
            ['Teléfono del cliente', $cliente->telefono],
            ['Celular fiscal', $cliente->telefono_celular_fiscal],
            ['Teléfono fiscal', $cliente->telefono_fiscal],
        ];

        // ~11.300 clientes tienen el teléfono dentro del nombre (ver NombreCliente).
        $candidatos[] = ['Teléfono escrito en el nombre', NombreCliente::telefonoEnNombre($cliente)];

        foreach ($cliente->contactos()->get() as $contacto) {
            $nombre = trim($contacto->nombre.' '.$contacto->apellido) ?: 'contacto';
            $candidatos[] = ['Celular de '.$nombre, $contacto->telefono_celular];
            $candidatos[] = ['Teléfono de '.$nombre, $contacto->telefono];
        }

        $telefonos = [];
        $vistos = [];
        foreach ($candidatos as [$origen, $valor]) {
            if (blank($valor)) {
                continue;
            }

            $normalizado = $this->normalizador->normalizar($valor);
            $clave = $normalizado['e164'] ?? 'crudo:'.$valor;
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;

            $telefonos[] = [
                'origen' => $origen,
                'valor_original' => (string) $valor,
                'e164' => $normalizado['e164'],
                'seguro' => $normalizado['seguro'],
            ];
        }

        return $telefonos;
    }
}
