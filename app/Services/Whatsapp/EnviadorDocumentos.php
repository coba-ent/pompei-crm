<?php

namespace App\Services\Whatsapp;

use App\Enums\Whatsapp\DatoPlantilla;
use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Enums\Whatsapp\EstadoMensaje;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappMensaje;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Models\User;
use App\Services\Whatsapp\Documentos\DocumentoEnviable;
use Illuminate\Support\Facades\Cache;

/**
 * Spec 117 — envío de un documento (Venta, Presupuesto, …) por WhatsApp, uno por vez.
 *
 * Orden: validar → candado contra el doble clic → PDF (el mismo de "Ver Detalle") → subirlo a
 * Meta → mandar la plantilla del uso → registrar. Sin reintento automático (research R13): si Meta
 * no responde, el envío queda "Falló" y el usuario decide.
 */
class EnviadorDocumentos
{
    public function __construct(
        private readonly ClienteWhatsapp $cliente,
        private readonly RenderizadorPlantilla $renderizador,
        private readonly TelefonosCliente $telefonos,
    ) {}

    /** Motivo por el que todavía no se puede enviar con este uso, o null si está todo listo. */
    public function motivoNoListo(UsoPlantilla $uso): ?string
    {
        $configuracion = WhatsappConfiguracion::instancia();

        if (! $configuracion->configurada()) {
            return 'La integración con WhatsApp no está configurada.';
        }

        if ($configuracion->estado === EstadoConexionWhatsapp::Caida) {
            return 'La conexión con WhatsApp está caída: '.($configuracion->ultimo_error ?: 'Meta rechazó las credenciales.');
        }

        if ($configuracion->estado !== EstadoConexionWhatsapp::Conectada) {
            return 'La conexión con WhatsApp todavía no se verificó ("Probar conexión" en Configuración → WhatsApp).';
        }

        return WhatsappUsoPlantilla::para($uso)->motivoNoListo();
    }

    public function contexto(DocumentoEnviable $documento): array
    {
        $telefonos = $this->telefonos->de($documento->cliente());
        $propuesto = collect($telefonos)->first(fn ($t) => $t['e164'] !== null);
        $motivo = $this->motivoNoListo($documento->uso());

        $vistaPrevia = null;
        if ($motivo === null) {
            $uso = WhatsappUsoPlantilla::para($documento->uso());
            $valores = $this->renderizador->valores($uso->plantilla, $uso->mapa_variables ?? [], $documento->datos());
            // Misma vista previa con una marca en lugar del nombre: el modal la reemplaza en vivo
            // con lo que se escriba en "Nombre para el saludo".
            $conMarca = $this->renderizador->valores($uso->plantilla, $uso->mapa_variables ?? [], $this->datosCon($documento, self::MARCA_NOMBRE));
            $cuerpoConMarca = $this->renderizador->vistaPrevia($uso->plantilla, $conMarca);
            $vistaPrevia = [
                'plantilla' => $uso->plantilla->nombre,
                'archivo_nombre' => $documento->uso()->requiereDocumento() ? $this->nombreArchivo($documento) : null,
                'cuerpo' => $this->renderizador->vistaPrevia($uso->plantilla, $valores),
                'cuerpo_con_marca' => str_contains($cuerpoConMarca, self::MARCA_NOMBRE) ? $cuerpoConMarca : null,
                'marca_nombre' => self::MARCA_NOMBRE,
                'nombre_saludo' => $documento->datos()[DatoPlantilla::ClienteNombre->value] ?? null,
                'nombre_reemplazo' => DatoPlantilla::ClienteNombre->reemplazo(),
            ];
        }

        return [
            'listo' => $motivo === null,
            'motivo' => $motivo,
            'documento' => $documento->etiqueta(),
            'cliente' => $documento->cliente()?->nombre,
            'telefonos' => $telefonos,
            'telefono_propuesto' => $propuesto['e164'] ?? null,
            'telefono_propuesto_seguro' => (bool) ($propuesto['seguro'] ?? false),
            'vista_previa' => $vistaPrevia,
            'envios_anteriores' => WhatsappMensaje::query()
                ->salientes()
                ->delOrigen($documento->tipo(), $documento->id())
                ->with('usuario:id,name')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (WhatsappMensaje $m) => self::resumen($m))
                ->all(),
        ];
    }

    /**
     * @return array{ok: bool, status: int, mensaje: string, envio?: array}
     */
    public function enviar(DocumentoEnviable $documento, string $telefono, bool $guardarEnCliente, ?User $usuario, ?string $nombreSaludo = null): array
    {
        if ($motivo = $this->motivoNoListo($documento->uso())) {
            return ['ok' => false, 'status' => 422, 'mensaje' => $motivo];
        }

        if (! NormalizadorTelefono::valido($telefono)) {
            return ['ok' => false, 'status' => 422, 'mensaje' => 'El teléfono tiene que estar en formato internacional, por ejemplo +5491155556666.'];
        }

        $candado = Cache::lock('whatsapp:envio:'.$documento->tipo().':'.$documento->id(), 60);
        if (! $candado->get()) {
            return ['ok' => false, 'status' => 409, 'mensaje' => 'Este documento ya se está enviando. Esperá unos segundos.'];
        }

        try {
            return $this->enviarConCandado($documento, $telefono, $guardarEnCliente, $usuario, $nombreSaludo);
        } finally {
            $candado->release();
        }
    }

    private function enviarConCandado(DocumentoEnviable $documento, string $telefono, bool $guardarEnCliente, ?User $usuario, ?string $nombreSaludo): array
    {
        $uso = WhatsappUsoPlantilla::para($documento->uso());
        $plantilla = $uso->plantilla;
        $valores = $this->renderizador->valores($plantilla, $uso->mapa_variables ?? [], $this->datosCon($documento, $nombreSaludo));

        // Spec 118: un uso sin documento (recordatorio de recambio) manda sólo la plantilla.
        $conDocumento = $documento->uso()->requiereDocumento();
        $pdf = null;
        if ($conDocumento) {
            try {
                $pdf = $documento->pdf();
            } catch (\Throwable $e) {
                report($e);

                return ['ok' => false, 'status' => 500, 'mensaje' => 'No se pudo generar el PDF del documento. No se envió nada.'];
            }
        }

        $nombreArchivo = $pdf ? $this->nombreArchivo($documento, $pdf->nombreArchivo) : null;

        $base = [
            'direccion' => WhatsappMensaje::SALIENTE,
            'telefono' => $telefono,
            'cliente_id' => $documento->cliente()?->id,
            'origen_tipo' => $documento->tipo(),
            'origen_id' => $documento->id(),
            'origen_etiqueta' => mb_substr($documento->etiqueta(), 0, 150),
            'uso' => $documento->uso()->value,
            'plantilla_id' => $plantilla->id,
            'tipo' => 'template',
            'cuerpo' => $this->renderizador->vistaPrevia($plantilla, $valores),
            'archivo_nombre' => $nombreArchivo,
            'usuario_id' => $usuario?->id,
        ];

        $mediaId = null;
        if ($pdf) {
            $subida = $this->cliente->subirMedia($pdf->contenido, $nombreArchivo);
            if (! $subida->ok || ! $subida->get('id')) {
                return $this->registrarFalla($base, $subida);
            }
            $mediaId = (string) $subida->get('id');
            $base['media_id'] = $mediaId;
        }

        $respuesta = $this->cliente->enviarMensaje($this->renderizador->payload(
            $plantilla,
            $telefono,
            $this->renderizador->componentes($plantilla, $valores, $mediaId, $nombreArchivo),
        ));

        $wamid = $respuesta->get('messages.0.id');
        if (! $respuesta->ok || ! $wamid) {
            return $this->registrarFalla($base, $respuesta);
        }

        $mensaje = WhatsappMensaje::create($base + [
            'wamid' => $wamid,
            'estado' => EstadoMensaje::Aceptado,
        ]);

        if ($guardarEnCliente && ($cliente = $documento->cliente())) {
            $cliente->forceFill(['telefono_celular' => $telefono])->save();
        }

        return [
            'ok' => true,
            'status' => 200,
            'mensaje' => 'Enviado — esperando confirmación de entrega.',
            'envio' => self::resumen($mensaje->load('usuario:id,name')),
        ];
    }

    /**
     * Mensaje de prueba (FR-025): una plantilla aprobada cualquiera. Las variables se completan con
     * "Prueba" y, si lleva PDF de encabezado, se usa el PDF de ejemplo.
     */
    public function enviarPrueba(WhatsappPlantilla $plantilla, string $telefono, ?User $usuario, PlantillasSugeridas $sugeridas): array
    {
        if (! WhatsappConfiguracion::instancia()->configurada()) {
            return ['ok' => false, 'status' => 422, 'mensaje' => 'La integración con WhatsApp no está configurada.'];
        }

        $valores = array_fill_keys($plantilla->listaVariables(), 'Prueba');
        $base = [
            'direccion' => WhatsappMensaje::SALIENTE,
            'telefono' => $telefono,
            'origen_tipo' => 'prueba',
            'origen_etiqueta' => 'Mensaje de prueba',
            'plantilla_id' => $plantilla->id,
            'tipo' => 'template',
            'cuerpo' => $this->renderizador->vistaPrevia($plantilla, $valores),
            'es_prueba' => true,
            'usuario_id' => $usuario?->id,
        ];

        $mediaId = null;
        $nombreArchivo = null;
        if ($plantilla->conDocumento()) {
            $nombreArchivo = 'Ejemplo.pdf';
            $subida = $this->cliente->subirMedia($sugeridas->pdfEjemplo(), $nombreArchivo);
            if (! $subida->ok || ! $subida->get('id')) {
                return $this->registrarFalla($base, $subida);
            }
            $mediaId = (string) $subida->get('id');
            $base['media_id'] = $mediaId;
            $base['archivo_nombre'] = $nombreArchivo;
        }

        $respuesta = $this->cliente->enviarMensaje($this->renderizador->payload(
            $plantilla,
            $telefono,
            $this->renderizador->componentes($plantilla, $valores, $mediaId, $nombreArchivo),
        ));

        $wamid = $respuesta->get('messages.0.id');
        if (! $respuesta->ok || ! $wamid) {
            return $this->registrarFalla($base, $respuesta);
        }

        WhatsappMensaje::create($base + ['wamid' => $wamid, 'estado' => EstadoMensaje::Aceptado]);

        return ['ok' => true, 'status' => 200, 'mensaje' => 'Mensaje de prueba enviado — esperando confirmación de entrega.'];
    }

    private function registrarFalla(array $base, RespuestaWhatsapp $respuesta): array
    {
        $mensaje = WhatsappMensaje::create($base + [
            'estado' => EstadoMensaje::Fallido,
            'fallido_en' => now(),
            'error_codigo' => $respuesta->codigoError !== null ? (string) $respuesta->codigoError : ($respuesta->sinRespuesta ? 'timeout' : null),
            'error_mensaje' => mb_substr((string) $respuesta->mensajeError, 0, 500),
        ]);

        return [
            'ok' => false,
            'status' => 200,
            'mensaje' => $respuesta->mensajeError ?: 'Meta rechazó el envío.',
            'envio' => self::resumen($mensaje->load('usuario:id,name')),
        ];
    }

    private function nombreArchivo(DocumentoEnviable $documento, ?string $nombre = null): string
    {
        if ($nombre) {
            return $nombre;
        }

        $numero = $documento->datos()[DatoPlantilla::DocumentoNumero->value] ?? '';
        $limpio = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $numero) ?: 'sn';

        return ucfirst($documento->tipo()).'-'.$limpio.'.pdf';
    }

    private const MARCA_NOMBRE = '[[NOMBRE]]';

    /**
     * Los datos del documento con el nombre del saludo que escribió el usuario en el modal (las ventas
     * de mostrador no saben a quién le hablan). Vacío = el que se deduce del cliente.
     */
    private function datosCon(DocumentoEnviable $documento, ?string $nombreSaludo): array
    {
        $datos = $documento->datos();
        $nombre = RenderizadorPlantilla::sanear((string) $nombreSaludo);
        if ($nombre !== '') {
            $datos[DatoPlantilla::ClienteNombre->value] = mb_substr($nombre, 0, 60);
        }

        return $datos;
    }

    public static function resumen(WhatsappMensaje $m): array
    {
        return [
            'id' => $m->id,
            'fecha' => $m->created_at?->format('d/m/Y H:i'),
            'telefono' => $m->telefono,
            'usuario' => $m->usuario?->name,
            'estado' => $m->estado->value,
            'estado_etiqueta' => $m->estado->etiqueta(),
            'estado_badge' => $m->estado->badge(),
            'error' => $m->error_mensaje,
        ];
    }
}
