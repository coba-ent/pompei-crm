<?php

namespace App\Services\MercadoLibre\Bot;

use App\Models\ComprobanteFiscal;

/** Las facturas que se le pueden mandar a un comprador, o el motivo por el que no (spec 127). */
final class ResultadoFacturas
{
    public const SIN_VENTA = 'sin_venta';

    public const SIN_FACTURA = 'sin_factura';

    public const FALTA_UNA = 'falta_una';

    public const NOTA_CREDITO = 'nota_credito';

    public const OTRA_LETRA = 'otra_letra';

    public const OTRO_CUIT = 'otro_cuit';

    public const ESTA_MAL = 'esta_mal';

    /** @param list<ComprobanteFiscal> $facturas */
    private function __construct(
        public readonly array $facturas,
        public readonly ?string $motivo = null,
        public readonly ?string $texto = null,
    ) {}

    /** @param list<ComprobanteFiscal> $facturas */
    public static function correctas(array $facturas): self
    {
        return new self($facturas);
    }

    public static function no(string $motivo, ?string $texto = null): self
    {
        return new self([], $motivo, $texto ?? [
            self::SIN_VENTA => 'La compra todavía no tiene venta en el CRM.',
            self::SIN_FACTURA => 'La venta todavía no tiene factura aprobada.',
            self::FALTA_UNA => 'La compra tiene varias ventas y falta facturar alguna.',
            self::NOTA_CREDITO => 'La factura tiene una nota de crédito: revisala antes de enviarla.',
            self::OTRO_CUIT => 'El CUIT que escribió el comprador no es el de la factura.',
            self::ESTA_MAL => 'El comprador dice que la factura está mal.',
        ][$motivo] ?? null);
    }

    public function ok(): bool
    {
        return $this->motivo === null;
    }

    /** @return list<int> ordenados, para comparar */
    public function ids(): array
    {
        $ids = array_map(fn (ComprobanteFiscal $f) => (int) $f->id, $this->facturas);
        sort($ids);

        return $ids;
    }
}
