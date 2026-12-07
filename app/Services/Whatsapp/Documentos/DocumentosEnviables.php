<?php

namespace App\Services\Whatsapp\Documentos;

use App\Models\Presupuesto;
use App\Models\Venta;
use App\Services\Documentos\GeneradorPdf;

/** Spec 117 — registro de los tipos de documento que se pueden enviar por WhatsApp. */
class DocumentosEnviables
{
    /** @var array<string, array{0: class-string, 1: class-string<DocumentoEnviable>}> */
    private const TIPOS = [
        'venta' => [Venta::class, VentaEnviable::class],
        'presupuesto' => [Presupuesto::class, PresupuestoEnviable::class],
    ];

    public function __construct(private readonly GeneradorPdf $generador) {}

    public static function existe(string $tipo): bool
    {
        return isset(self::TIPOS[$tipo]);
    }

    /** null si el tipo no existe o el documento no está (eliminado, por ejemplo). */
    public function resolver(string $tipo, int $id): ?DocumentoEnviable
    {
        if (! self::existe($tipo)) {
            return null;
        }

        [$modelo, $adaptador] = self::TIPOS[$tipo];
        $documento = $modelo::query()->find($id);

        return $documento ? new $adaptador($documento, $this->generador) : null;
    }
}
