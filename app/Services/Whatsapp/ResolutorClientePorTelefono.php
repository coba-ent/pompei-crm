<?php

namespace App\Services\Whatsapp;

use App\Models\Cliente;
use App\Models\ClienteContacto;

/**
 * Spec 117 (research R10) — a qué cliente pertenece un número de WhatsApp.
 *
 * Meta manda el número sólo en dígitos (`5491155556666`) y los del CRM están cargados a mano, sin
 * formato. Se buscan candidatos por los últimos 4 dígitos (LIKE, portable a SQLite) y se comparan
 * normalizados por los últimos 10. Si coincide **un** cliente se asocia; si ninguno o varios, no.
 */
class ResolutorClientePorTelefono
{
    /** `nombre` incluido: ~11.300 clientes tienen el teléfono escrito en el nombre (ver NombreCliente). */
    private const COLUMNAS_CLIENTE = ['telefono_celular', 'telefono', 'telefono_celular_fiscal', 'telefono_fiscal', 'nombre'];

    public function __construct(private readonly NormalizadorTelefono $normalizador) {}

    public function resolver(?string $telefono): ?int
    {
        $buscado = NormalizadorTelefono::ultimosDiez($telefono);
        if (! $buscado) {
            return null;
        }

        $sufijo = substr($buscado, -4);
        $ids = [];

        $clientes = Cliente::query()
            ->where(function ($q) use ($sufijo) {
                foreach (self::COLUMNAS_CLIENTE as $columna) {
                    $q->orWhere($columna, 'like', '%'.$sufijo[0].'%'.$sufijo[1].'%'.$sufijo[2].'%'.$sufijo[3].'%');
                }
            })
            ->get(array_merge(['id'], self::COLUMNAS_CLIENTE));

        foreach ($clientes as $cliente) {
            foreach (self::COLUMNAS_CLIENTE as $columna) {
                $valor = $columna === 'nombre' ? NombreCliente::telefonoEnNombre($cliente) : $cliente->{$columna};
                if ($this->coincide($valor, $buscado)) {
                    $ids[$cliente->id] = true;
                }
            }
        }

        $contactos = ClienteContacto::query()
            ->where(fn ($q) => $q->where('telefono_celular', 'like', '%'.$sufijo[0].'%'.$sufijo[1].'%'.$sufijo[2].'%'.$sufijo[3].'%')
                ->orWhere('telefono', 'like', '%'.$sufijo[0].'%'.$sufijo[1].'%'.$sufijo[2].'%'.$sufijo[3].'%'))
            ->get(['cliente_id', 'telefono_celular', 'telefono']);

        foreach ($contactos as $contacto) {
            if ($this->coincide($contacto->telefono_celular, $buscado) || $this->coincide($contacto->telefono, $buscado)) {
                $ids[$contacto->cliente_id] = true;
            }
        }

        return count($ids) === 1 ? (int) array_key_first($ids) : null;
    }

    private function coincide(?string $valor, string $ultimosDiez): bool
    {
        if (blank($valor)) {
            return false;
        }

        $e164 = $this->normalizador->normalizar($valor)['e164'];

        return $e164 !== null && NormalizadorTelefono::ultimosDiez($e164) === $ultimosDiez;
    }
}
