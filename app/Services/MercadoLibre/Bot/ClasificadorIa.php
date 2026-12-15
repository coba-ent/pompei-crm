<?php

namespace App\Services\MercadoLibre\Bot;

/**
 * Clasifica una tanda en un caso del catálogo (spec 125, R2/R3). La IA nunca
 * redacta: sólo dice qué caso es y con qué confianza. Detrás de esta interfaz
 * para poder cambiar de proveedor sin tocar el resto.
 */
interface ClasificadorIa
{
    public function clasificar(Tanda $tanda, ContextoTanda $contexto, CatalogoCasos $catalogo, ?string $modelo = null): ResultadoClasificacion;
}
