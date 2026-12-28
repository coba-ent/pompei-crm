<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\ComprobanteFiscal;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreRespuestaEnviada;
use App\Models\Integraciones\MercadoLibreSugerencia;
use App\Services\Documentos\GeneradorPdf;
use App\Services\MercadoLibre\Bot\FacturasDeLaCompra;
use App\Services\MercadoLibre\Bot\GestionesMercadoLibre;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use App\Services\MercadoLibre\RespuestaMercadoLibre;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Envía la respuesta real a Mercado Libre vía `ClienteMercadoLibre` (único
 * punto de salida, R5 de research.md) y audita el resultado (FR-006/FR-008).
 * El guard de doble respuesta (FR-007) se apoya en el índice único de
 * `ml_respuestas_enviadas` — la verificación previa evita el viaje de red
 * innecesario, pero la garantía real es la constraint de base de datos.
 */
class EnvioRespuestaMercadoLibre
{
    /** Usuario "agente de mensajería" de ML para Argentina (documentación oficial, 30/11/2026). */
    public const AGENTE_MLA = '3037674934';

    /** Más que el peor caso de subir varias facturas con reintentos. */
    private const CANDADO_SEGUNDOS = 180;

    public function __construct(
        private readonly ClienteMercadoLibre $cliente,
        private readonly FacturasDeLaCompra $facturas,
        private readonly GeneradorPdf $pdf,
        private readonly GestionesMercadoLibre $gestiones,
        private readonly BloqueoConversacionMercadoLibre $bloqueo,
    ) {}

    /**
     * @param  bool  $adjuntarFactura  manda las facturas de la sugerencia o, si no trae, las de la compra;
     *                                 cuáles son lo decide siempre el servidor (spec 127, FR-004)
     * @param  ?int  $usuarioId  null = la manda el bot sola (spec 131, fuera de horario)
     * @param  bool  $automatica  se marca así en la bandeja (spec 131)
     * @return array{ok: bool, status: int, message?: string}
     */
    public function enviar(MercadoLibreConversacion $conversacion, string $texto, ?int $usuarioId, ?int $sugerenciaId = null, bool $adjuntarFactura = false, bool $automatica = false): array
    {
        // El índice único frena el segundo registro, pero para entonces el mensaje ya salió dos veces:
        // el candado se toma antes de hablar con Mercado Libre (FR-012).
        $candado = Cache::lock("ml:responder:{$conversacion->id}", self::CANDADO_SEGUNDOS);

        if (! $candado->get()) {
            return ['ok' => false, 'status' => 409, 'message' => 'Ya se está enviando una respuesta en esta conversación.'];
        }

        try {
            return $this->enviarConCandado($conversacion, $texto, $usuarioId, $sugerenciaId, $adjuntarFactura, $automatica);
        } finally {
            $candado->release();
        }
    }

    /** @return array{ok: bool, status: int, message?: string} */
    private function enviarConCandado(MercadoLibreConversacion $conversacion, string $texto, ?int $usuarioId, ?int $sugerenciaId, bool $adjuntarFactura, bool $automatica): array
    {
        // Mercado Libre sólo documenta esta API para el vendedor: en una compra se contesta desde allá.
        if ($conversacion->esCompra()) {
            return $this->rechazo('Es una compra: contestale al vendedor desde Mercado Libre.');
        }

        // reorder() es necesario: la relación mensajes() ya trae orderBy('enviado_en') ascendente
        // (spec 032) — encadenar latest() sin reorder() apila un segundo ORDER BY sobre la misma
        // columna que MySQL no usa para desempatar el primero, devolviendo el más antiguo en vez
        // del más reciente (bug real detectado al escribir los tests de spec 033, T022).
        $mensaje = $conversacion->mensajes()->where('origen', 'comprador')->reorder('enviado_en', 'desc')->first();

        if (! $mensaje instanceof MercadoLibreMensaje) {
            return ['ok' => false, 'status' => 422, 'message' => 'La conversación no tiene ningún mensaje del comprador para responder.'];
        }

        // Spec 126 (R7): la sugerencia se audita si es de esta conversación y sigue vigente, aunque
        // no sea del último mensaje ("necesito factura" y media hora después "gracias").
        $sugerencia = $sugerenciaId
            ? $conversacion->sugerencias()->vigentes()->whereNotNull('texto_sugerido')->find($sugerenciaId)
            : null;

        $posterior = (bool) $sugerencia?->esPosterior();

        if ($posterior && ! $adjuntarFactura) {
            return $this->rechazo('Esta sugerencia sólo sirve para mandar la factura.');
        }

        // La eligió una persona, sin una sugerencia que la traiga.
        $aMano = $adjuntarFactura && (! $sugerenciaId || $sugerencia?->idsAdjuntos() === []);

        // Única excepción a "una respuesta por mensaje": mandar la factura (FR-015).
        if (! $posterior && $mensaje->respuestaExitosa()->exists()) {
            if (! $aMano) {
                return $this->rechazo('Esta conversación ya fue respondida.');
            }
            $posterior = true;
        }

        // Con un reclamo abierto o la venta cancelada, Mercado Libre rechaza el envío con un 403 que
        // se veía como "falta de permisos". Se pregunta antes de subir la factura y de enviar.
        $lecturaPack = null;
        if ($conversacion->tipo !== 'pregunta') {
            $lecturaPack = $this->bloqueo->leer($conversacion);
            if ($aviso = BloqueoConversacionMercadoLibre::texto($conversacion->bloqueo_ml)) {
                return $this->rechazo($aviso) + ['bloqueada' => true];
            }
        }

        $adjuntos = [];

        if ($adjuntarFactura) {
            $subidos = $aMano ? $this->subirDeLaCompra($conversacion) : $this->subirDeLaSugerencia($conversacion, $sugerencia);
            if (is_string($subidos)) {
                return $this->rechazo($subidos);
            }
            $adjuntos = $subidos;
        }

        $respuestaMl = $conversacion->tipo === 'pregunta'
            ? $this->cliente->enviar('mensajeria_responder_pregunta', 'POST', '/answers', [
                'question_id' => (int) $mensaje->ml_id,
                'text' => $texto,
            ])
            : $this->enviarPostVenta($conversacion, $texto, array_column($adjuntos, 'ml_adjunto_id'), $lecturaPack);

        $resultado = $respuestaMl->exito ? 'exito' : 'error';

        try {
            DB::transaction(function () use ($mensaje, $texto, $usuarioId, $resultado, $respuestaMl, $conversacion, $sugerencia, $posterior, $adjuntos, $automatica) {
                MercadoLibreRespuestaEnviada::create([
                    'ml_mensaje_id' => $mensaje->id,
                    'texto_enviado' => $texto,
                    'usuario_id' => $usuarioId,
                    'enviado_en' => now(),
                    'resultado' => $resultado,
                    'error_mensaje' => $respuestaMl->exito ? null : $respuestaMl->mensajeError,
                    'ml_sugerencia_id' => $sugerencia?->id,
                    // Sacarle o agregarle la factura también es cambiarla.
                    'sugerencia_editada' => $sugerencia
                        ? Str::squish($texto) !== Str::squish((string) $sugerencia->texto_sugerido) || ($sugerencia->idsAdjuntos() !== []) !== ($adjuntos !== [])
                        : null,
                    'posterior' => $posterior,
                    'adjuntos' => $adjuntos
                        ? array_map(fn ($a) => ['comprobante_id' => $a['comprobante_id'], 'ml_adjunto_id' => $a['ml_adjunto_id']], $adjuntos)
                        : null,
                ]);

                if ($resultado === 'exito') {
                    // Sin esto la respuesta queda auditada pero nunca aparece en el historial
                    // del chat (bug real detectado 02/08/2026: el envío "funcionaba" pero la
                    // conversación no mostraba el mensaje propio enviado).
                    $enviadoEn = now();

                    // Spec 124: la respuesta a una pregunta se guarda con `{question_id}-r`, la misma
                    // clave con la que la registra la recepción cuando ML re-notifica la pregunta
                    // contestada — si no, quedaría duplicada en el historial.
                    $mlIdRespuesta = $conversacion->tipo === 'pregunta'
                        ? $mensaje->ml_id.'-r'
                        : (string) ($respuestaMl->datos['id'] ?? $respuestaMl->datos['message_id'] ?? 'resp-'.Str::uuid());

                    MercadoLibreMensaje::firstOrCreate(['ml_id' => $mlIdRespuesta], [
                        'ml_conversacion_id' => $conversacion->id,
                        'origen' => 'negocio',
                        // La misma forma con la que se reciben los adjuntos (RecepcionMensajeMercadoLibre).
                        'texto' => $texto.($adjuntos ? RecepcionMensajeMercadoLibre::LEYENDA_ADJUNTO : ''),
                        'adjuntos' => $adjuntos ? array_column($adjuntos, 'archivo') : null,
                        'enviado_en' => $enviadoEn,
                        'automatica' => $automatica,
                    ]);

                    if ($adjuntos) {
                        $this->gestiones->facturaEnviada($conversacion, $usuarioId);
                    }

                    $conversacion->update(['estado' => 'respondida', 'ultimo_mensaje_en' => $enviadoEn]);
                }
            });
        } catch (QueryException $e) {
            // Colisión de carrera contra el índice único (dos usuarios respondiendo a la
            // vez) — FR-007: la que llega primero gana, la otra se rechaza igual.
            return ['ok' => false, 'status' => 422, 'message' => 'Esta conversación ya fue respondida.'];
        }

        if (! $respuestaMl->exito) {
            return ['ok' => false, 'status' => 422, 'message' => $respuestaMl->mensajeError ?? 'Mercado Libre rechazó el envío.'];
        }

        return ['ok' => true, 'status' => 200];
    }

    /** @return array{ok: false, status: int, message: string} */
    private function rechazo(string $mensaje): array
    {
        return ['ok' => false, 'status' => 422, 'message' => $mensaje];
    }

    /** @return list<array<string, mixed>>|string motivo del rechazo */
    private function subirDeLaCompra(MercadoLibreConversacion $conversacion): array|string
    {
        $facturas = $this->facturas->paraAdjuntar($conversacion)['facturas'];

        if (! $facturas) {
            return 'No se envió: la venta no tiene una factura aprobada.';
        }

        // Ya contestada y ya mandada: es un segundo envío de lo mismo. Si el comprador vuelve a escribir, se puede.
        if ($conversacion->fresh()->estado === 'respondida' && ! array_diff(array_column($facturas, 'id'), $this->facturas->enviadas($conversacion))) {
            return 'La factura ya se le mandó al comprador.';
        }

        return $this->subirFacturas($facturas);
    }

    /**
     * Vuelve a comprobar que la factura corresponda: pudo tener una nota de crédito desde que se sugirió (FR-008).
     *
     * @return list<array<string, mixed>>|string motivo del rechazo
     */
    private function subirDeLaSugerencia(MercadoLibreConversacion $conversacion, ?MercadoLibreSugerencia $sugerencia): array|string
    {
        if (! $sugerencia || $sugerencia->idsAdjuntos() === []) {
            return 'La sugerencia con la factura ya no está disponible. Volvé a abrir la conversación.';
        }

        $r = $this->facturas->para($conversacion);

        if (! $r->ok() || $r->ids() !== $sugerencia->idsAdjuntos()) {
            return 'No se envió: '.($r->texto ?? 'la factura de la venta cambió.');
        }

        return $this->subirFacturas($r->facturas);
    }

    /**
     * Si falla una, no se manda nada (FR-009).
     *
     * @param  list<ComprobanteFiscal>  $facturas
     * @return list<array{comprobante_id: int, ml_adjunto_id: string, archivo: array<string, mixed>}>|string motivo del rechazo
     */
    private function subirFacturas(array $facturas): array|string
    {
        $sitio = MercadoLibreCuenta::conectada()->value('site_id') ?: 'MLA';
        $subidas = [];

        foreach ($facturas as $factura) {
            $pdf = $this->pdf->factura($factura->comprobantable);
            $respuesta = $this->cliente->subirArchivo('mensajeria_subir_adjunto', "/messages/attachments?tag=post_sale&site_id={$sitio}", $pdf->nombreArchivo, $pdf->contenido);
            $id = (string) ($respuesta->datos['id'] ?? '');

            if ($respuesta->fallo() || $id === '') {
                return 'No se pudo adjuntar la factura, no se envió nada: '.($respuesta->mensajeError ?? 'Mercado Libre no aceptó el archivo.');
            }

            $subidas[] = [
                'comprobante_id' => $factura->id,
                'ml_adjunto_id' => $id,
                'archivo' => ['id' => $id, 'nombre' => $pdf->nombreArchivo, 'tipo' => 'application/pdf', 'tamano' => strlen($pdf->contenido), 'peligroso' => false],
            ];
        }

        return $subidas;
    }

    /**
     * `POST /messages/packs/{pack_id}/sellers/{seller_id}?tag=post_sale` (confirmado 02/08/2026
     * contra developers.mercadolibre.com.ar/es_ar/mensajeria-post-venta). `pack_id` puede ser el
     * `order_id` si no hay pack real (documentado explícitamente). `from` es SIEMPRE el vendedor
     * (la cuenta conectada), `to` el comprador — invertirlos hace que ML rechace el envío.
     *
     * `pack_id_ml` (el dato crudo de ML, siempre presente) — no `orden?->ml_order_id` (esa FK
     * puede ser NULL si la orden todavía no se sincronizó al CRM, lo que armaba
     * `/messages/packs//sellers/...` → 404 de ML; bug real detectado 02/08/2026).
     */
    private function enviarPostVenta(MercadoLibreConversacion $conversacion, string $texto, array $adjuntos = [], ?RespuestaMercadoLibre $lectura = null): RespuestaMercadoLibre
    {
        // Sin adjuntos la clave no se manda: Mercado Libre pide sacarla.
        $extra = $adjuntos ? ['attachments' => $adjuntos] : [];

        $packId = (string) ($conversacion->pack_id_ml ?? '');
        $sellerId = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');

        // Spec 124 (R8): nueva arquitectura de mensajería de ML — si la conversación está mediada
        // por el agente de ML, `conversation_status.path` trae `/conversations/{type}` y hay que
        // enviar por esa ruta con el agente del sitio como destinatario (la ruta estándar da 409).
        // `mark_as_read=false`: leer el pack no puede marcar como leído lo que Pompei ve en ML.
        // La lectura ya la hizo el control de bloqueo antes de enviar: no se repite.
        $lectura ??= $this->cliente->obtener('mensajeria_post_venta_pack', "/messages/packs/{$packId}/sellers/{$sellerId}", [
            'tag' => 'post_sale', 'mark_as_read' => 'false', 'limit' => 1,
        ]);
        $ruta = $lectura->fallo() ? '' : (string) ($lectura->datos['conversation_status']['path'] ?? '');

        if (preg_match('#/conversations/([^/?]+)#', $ruta, $m)) {
            return $this->cliente->enviar('mensajeria_responder_post_venta', 'POST', "/messages/packs/{$packId}/sellers/{$sellerId}/conversations/{$m[1]}?tag=post_sale", [
                'from' => ['user_id' => $sellerId],
                'to' => ['user_id' => self::AGENTE_MLA],
                'text' => $texto,
            ] + $extra);
        }

        return $this->cliente->enviar('mensajeria_responder_post_venta', 'POST', "/messages/packs/{$packId}/sellers/{$sellerId}?tag=post_sale", [
            'from' => ['user_id' => $sellerId],
            'to' => ['user_id' => $conversacion->comprador_ml_id],
            'text' => $texto,
        ] + $extra);
    }
}
