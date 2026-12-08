<?php

namespace App\Services\Whatsapp;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Spec 117 (FR-009, research R8) — crea en Meta las plantillas que el CRM propone para cada uso.
 *
 * Meta exige un ejemplo del encabezado DOCUMENT al crear la plantilla; ese ejemplo se sube con la
 * Resumable Upload API (`/{app_id}/uploads`). Si algo falla, la pantalla indica crearla a mano en
 * WhatsApp Manager y sincronizar.
 */
class PlantillasSugeridas
{
    public const IDIOMA = 'es_AR';

    public function __construct(
        private readonly ClienteWhatsapp $cliente,
        private readonly SincronizadorPlantillas $sincronizador,
    ) {}

    /** @return array{ok: bool, status: int, mensaje: string, plantilla?: WhatsappPlantilla} */
    public function crear(UsoPlantilla $uso): array
    {
        $nombre = $uso->nombrePlantillaSugerida();
        if (WhatsappPlantilla::query()->where('nombre', $nombre)->where('idioma', self::IDIOMA)->where('estado', '!=', WhatsappPlantilla::ESTADO_ELIMINADA)->exists()) {
            return ['ok' => false, 'status' => 422, 'mensaje' => 'La plantilla "'.$nombre.'" ya existe en la cuenta. Sincronizá para ver su estado.'];
        }

        $manual = ' Podés crearla a mano en WhatsApp Manager → Plantillas (categoría '
            .($uso->categoriaSugerida() === 'MARKETING' ? 'Marketing' : 'Utilidad')
            .($uso->requiereDocumento() ? ', encabezado Documento' : ', sin encabezado')
            .', idioma Español (ARG)) y después sincronizar.';

        $handle = null;
        if ($uso->requiereDocumento()) {
            $pdf = $this->pdfEjemplo();
            $sesion = $this->cliente->crearSesionSubida('ejemplo.pdf', strlen($pdf));
            if (! $sesion->ok || ! $sesion->get('id')) {
                return ['ok' => false, 'status' => 200, 'mensaje' => 'No se pudo subir el PDF de ejemplo a Meta: '.$sesion->mensajeError.$manual];
            }

            $subida = $this->cliente->subirEjemplo((string) $sesion->get('id'), $pdf);
            if (! $subida->ok || ! $subida->get('h')) {
                return ['ok' => false, 'status' => 200, 'mensaje' => 'No se pudo subir el PDF de ejemplo a Meta: '.$subida->mensajeError.$manual];
            }
            $handle = (string) $subida->get('h');
        }

        $payload = $this->payload($uso, $handle);
        $creada = $this->cliente->crearPlantilla($payload);
        if (! $creada->ok || ! $creada->get('id')) {
            return ['ok' => false, 'status' => 200, 'mensaje' => 'Meta no aceptó la plantilla: '.$creada->mensajeError.$manual];
        }

        $plantilla = $this->sincronizador->guardar([
            'id' => $creada->get('id'),
            'name' => $nombre,
            'language' => self::IDIOMA,
            'category' => $creada->get('category', $uso->categoriaSugerida()),
            'status' => $creada->get('status', 'PENDING'),
            'parameter_format' => 'positional',
            'components' => $payload['components'],
        ]);
        $plantilla->forceFill(['sugerida_para' => $uso->value])->save();

        // Se asigna sola al uso si éste no tenía plantilla: queda "no lista" hasta que Meta la apruebe.
        $asignacion = WhatsappUsoPlantilla::para($uso);
        if (! $asignacion->plantilla_id) {
            $asignacion->fill(['plantilla_id' => $plantilla->id, 'mapa_variables' => $uso->mapaSugerido()])->save();
        }

        return [
            'ok' => true,
            'status' => 200,
            'mensaje' => 'Plantilla enviada a revisión de Meta. Suele aprobarse en minutos (hasta 24 horas): sincronizá para ver su estado.',
            'plantilla' => $plantilla,
        ];
    }

    public function payload(UsoPlantilla $uso, ?string $headerHandle): array
    {
        $ejemplo = [];
        foreach ($uso->mapaSugerido() as $dato) {
            $ejemplo[] = DatoPlantilla::from($dato)->ejemplo();
        }

        $componentes = [];
        if ($uso->requiereDocumento()) {
            $componentes[] = ['type' => 'HEADER', 'format' => 'DOCUMENT', 'example' => ['header_handle' => [(string) $headerHandle]]];
        }
        $componentes[] = ['type' => 'BODY', 'text' => $uso->cuerpoSugerido(), 'example' => ['body_text' => [$ejemplo]]];

        return [
            'name' => $uso->nombrePlantillaSugerida(),
            'language' => self::IDIOMA,
            'category' => $uso->categoriaSugerida(),
            'parameter_format' => 'positional',
            'components' => $componentes,
        ];
    }

    /** PDF de ejemplo (datos ficticios, marcado EJEMPLO) para crear plantillas y para el mensaje de prueba. */
    public function pdfEjemplo(): string
    {
        $html = '<html><body style="font-family: DejaVu Sans, sans-serif;">'
            .'<h1 style="color:#c00;">EJEMPLO</h1>'
            .'<p>Documento de ejemplo generado por el CRM para WhatsApp.</p>'
            .'<p>No es un comprobante.</p>'
            .'</body></html>';

        return Pdf::loadHTML($html)->output();
    }
}
