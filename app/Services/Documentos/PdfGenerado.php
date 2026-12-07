<?php

namespace App\Services\Documentos;

/** Spec 117 — bytes de un PDF generado más el nombre con el que lo ve quien lo recibe. */
final class PdfGenerado
{
    public function __construct(
        public readonly string $contenido,
        public readonly string $nombreArchivo,
    ) {}
}
