<?php

namespace App\Http\Controllers\Mensajeria;

use App\Http\Controllers\Controller;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Archivo de un mensaje de Mercado Libre (spec 127, R10). Pasa por el CRM porque el token no puede
 * llegar al navegador; no se guarda: son fotos y documentos de clientes.
 */
class AdjuntoController extends Controller
{
    public function __invoke(MercadoLibreMensaje $mensaje, int $indice, ClienteMercadoLibre $cliente): Response
    {
        $adjunto = array_values((array) $mensaje->adjuntos)[$indice] ?? null;
        abort_if($adjunto === null, 404);

        $clase = MercadoLibreMensaje::claseAdjunto($adjunto);
        abort_if($clase === 'bloqueado', 403, 'Mercado Libre marcó este archivo como peligroso.');

        $respuesta = $cliente->descargarArchivo('mensajeria_ver_adjunto', '/messages/attachments/'.rawurlencode((string) $adjunto['id']), [
            'tag' => 'post_sale', 'site_id' => MercadoLibreCuenta::conectada()->value('site_id') ?: 'MLA',
        ]);

        if ($respuesta->fallo() || (string) $respuesta->contenido === '') {
            return response('Mercado Libre no entregó el archivo. Puede que ya no esté disponible.', 502, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        // El tipo sale de la lista permitida, no de lo que diga el archivo: nada ejecutable va inline.
        $enPantalla = in_array($clase, ['imagen', 'pdf'], true);
        $nombre = Str::ascii((string) preg_replace('/[^\pL\pN ._-]+/u', '_', (string) ($adjunto['nombre'] ?? 'archivo'))) ?: 'archivo';

        return response($respuesta->contenido, 200, [
            'Content-Type' => $enPantalla ? strtolower((string) $adjunto['tipo']) : 'application/octet-stream',
            'Content-Disposition' => ($enPantalla ? 'inline' : 'attachment').'; filename="'.$nombre.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
