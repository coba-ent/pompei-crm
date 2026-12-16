<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreGestion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * Normaliza una notificación de webhook de Mercado Libre (topic `questions`
 * o `messages`) en `MercadoLibreConversacion`/`MercadoLibreMensaje`, de forma
 * idempotente ante reintentos (FR-004, research.md R4). Único responsable de
 * interpretar el shape de notificación — el controller sólo despacha acá, y el
 * importador de historial (spec 124) reutiliza `registrarPregunta()` y
 * `registrarMensajesPost()` para que lo importado quede idéntico a lo recibido.
 *
 * Shape de `topic=messages` confirmado (02/08/2026) contra
 * developers.mercadolibre.com.ar/es_ar/mensajeria-post-venta: a diferencia de
 * `questions` (donde `resource` es un path tipo `/questions/123`), acá
 * `resource` es directamente el `message_id` — se resuelve con
 * `GET /messages/{message_id}?tag=post_sale`, que NO marca el mensaje como leído.
 *
 * Spec 124: una pregunta re-notificada ya no se descarta — ML la vuelve a notificar
 * cuando se contesta (desde el CRM, la app de ML o el asistente automático de la
 * cuenta), y ahí se registra la respuesta y la conversación pasa a Respondida.
 */
class RecepcionMensajeMercadoLibre
{
    /** Leyenda que se agrega al texto de un mensaje con adjuntos (no se descargan). */
    public const LEYENDA_ADJUNTO = ' [Adjunto: ver en Mercado Libre]';

    private const ESTADOS_PREGUNTA_CERRADA = ['BANNED', 'DISABLED', 'DELETED', 'CLOSED_UNANSWERED', 'UNDER_REVIEW'];

    /** @var array<string, string|null> apodos ya resueltos en esta ejecución */
    private array $apodos = [];

    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /**
     * @return list<MercadoLibreMensaje> los mensajes nuevos creados en esta llamada (spec 033,
     *         R2 de research.md — el controller usa este resultado para despachar
     *         `GenerarSugerenciaMercadoLibre` sin que este servicio conozca esa preocupación).
     */
    public function procesar(array $payload): array
    {
        $topic = $payload['topic'] ?? null;
        $resource = $payload['resource'] ?? null;

        if (! is_string($resource) || $resource === '') {
            return [];
        }

        return match ($topic) {
            'questions' => $this->procesarPregunta($resource),
            'messages' => $this->procesarPostVenta($resource),
            default => [], // Topic no relevante para este módulo — se ignora (contracts §Casos de respuesta).
        };
    }

    /** @return list<MercadoLibreMensaje> */
    private function procesarPregunta(string $resource): array
    {
        if (! str_starts_with($resource, '/')) {
            return []; // `resource` de `questions` sí es un path (confirmado, R1) — si no lo es, no se toca.
        }

        $respuesta = $this->cliente->obtener('mensajeria_pregunta_detalle', $resource);

        if ($respuesta->fallo() || ! is_array($respuesta->datos)) {
            return [];
        }

        return $this->registrarPregunta($respuesta->datos);
    }

    /**
     * Registra una pregunta (cruda de la API de ML) y su respuesta si la tiene.
     *
     * @return list<MercadoLibreMensaje>
     */
    public function registrarPregunta(array $datos): array
    {
        $mlId = (string) ($datos['id'] ?? '');

        if ($mlId === '') {
            return [];
        }

        $itemId = (string) ($datos['item_id'] ?? '');
        $compradorId = (string) ($datos['from']['id'] ?? '');

        $conversacion = MercadoLibreConversacion::firstOrCreate(
            ['tipo' => 'pregunta', 'comprador_ml_id' => $compradorId, 'publicacion_id_ml' => $itemId],
            ['estado' => 'pendiente']
        );

        if (! $conversacion->ml_publicacion_producto_id && $itemId !== '') {
            $conversacion->ml_publicacion_producto_id = MercadoLibrePublicacionProducto::where('ml_item_id', $itemId)->value('id');
        }

        if (! $conversacion->comprador_nickname && $compradorId !== '') {
            $conversacion->comprador_nickname = $this->apodoUsuario($compradorId);
        }

        $creados = [];

        $pregunta = $this->crearMensaje($conversacion, $mlId, 'comprador', (string) ($datos['text'] ?? ''), $datos['date_created'] ?? null);
        if ($pregunta) {
            $creados[] = $pregunta;
        }

        $respuesta = $datos['answer'] ?? null;
        $textoRespuesta = is_array($respuesta) ? trim((string) ($respuesta['text'] ?? '')) : '';

        if ($textoRespuesta !== '') {
            $mensajeRespuesta = $this->crearMensaje(
                $conversacion, $mlId.'-r', 'negocio', $textoRespuesta,
                $respuesta['date_created'] ?? $datos['date_created'] ?? null
            );
            if ($mensajeRespuesta) {
                $creados[] = $mensajeRespuesta;
            }
        }

        $conversacion->recalcularEstado();

        // Pregunta borrada/bloqueada por ML y sin respuesta: si es la última del comprador, la
        // conversación queda Cerrada (no hay nada que contestar).
        if ($textoRespuesta === '' && in_array($datos['status'] ?? null, self::ESTADOS_PREGUNTA_CERRADA, true)) {
            $ultimaDelComprador = $conversacion->mensajes()->where('origen', 'comprador')->reorder('enviado_en', 'desc')->value('ml_id');
            if ($ultimaDelComprador === $mlId) {
                $conversacion->estado = 'cerrada';
            }
        }

        $conversacion->save();

        return $creados;
    }

    /** @return list<MercadoLibreMensaje> */
    private function procesarPostVenta(string $messageId): array
    {
        $respuesta = $this->cliente->obtener('mensajeria_post_venta_detalle', "/messages/{$messageId}", ['tag' => 'post_sale']);

        if ($respuesta->fallo() || ! is_array($respuesta->datos)) {
            return [];
        }

        $datos = $respuesta->datos;

        // Dos shapes de respuesta documentados: "con header" ({messages: [...]}) y el
        // formato viejo (el propio objeto es el mensaje, con `message_id` en vez de `id`
        // y `text` anidado en `text.plain`). Se normalizan ambos a la misma forma interna.
        $mensajesCrudos = $datos['messages'] ?? (isset($datos['message_id']) ? [$datos] : []);

        return $this->registrarMensajesPost($mensajesCrudos);
    }

    /**
     * Registra mensajes post-venta crudos de ML. `$packIdConocido` lo pasa el importador, que ya sabe
     * de qué pack los leyó (por si algún mensaje no trae `message_resources`).
     *
     * @param  array<int, array<string, mixed>>  $mensajesCrudos
     * @return list<MercadoLibreMensaje>
     */
    public function registrarMensajesPost(array $mensajesCrudos, ?string $packIdConocido = null): array
    {
        $miMlUserId = (string) (MercadoLibreCuenta::conectada()->value('ml_user_id') ?? '');
        $creados = [];
        $tocadas = [];

        foreach ($mensajesCrudos as $mensaje) {
            $mlId = (string) ($mensaje['id'] ?? $mensaje['message_id'] ?? '');
            $packId = $this->resolverPackId($mensaje) ?? $packIdConocido;

            if ($mlId === '' || ! $packId) {
                continue;
            }

            $fromId = (string) ($mensaje['from']['user_id'] ?? '');
            $esNegocio = $fromId !== '' && $fromId === $miMlUserId;

            // Clave de deduplicación: `pack_id_ml` (el dato crudo de ML), no `ml_orden_id` —
            // esa FK puede ser NULL para varios packs distintos sin sincronizar todavía, y
            // dedupear por ahí pisaría conversaciones de compradores distintos entre sí.
            $vendedorAjeno = $this->vendedorAjeno($mensaje, $miMlUserId);
            $conversacion = $vendedorAjeno !== null
                ? $this->conversacionDeCompra($packId, $vendedorAjeno)
                : MercadoLibreConversacion::firstOrCreate(
                    ['tipo' => 'post_venta', 'pack_id_ml' => $packId],
                    ['comprador_ml_id' => $this->compradorId($mensaje, $miMlUserId), 'estado' => 'pendiente']
                );

            if (! $conversacion->esCompra()) {
                $this->completarDatosDeOrden($conversacion);
            }

            $texto = is_array($mensaje['text'] ?? null) ? (string) ($mensaje['text']['plain'] ?? '') : (string) ($mensaje['text'] ?? '');
            $adjuntos = self::adjuntos($mensaje);
            if (! empty($mensaje['message_attachments']) || ! empty($mensaje['attachments'])) {
                $texto .= self::LEYENDA_ADJUNTO;
            }
            $fecha = $mensaje['message_date']['created'] ?? $mensaje['date_created'] ?? $mensaje['date'] ?? null;

            $creado = $this->crearMensaje($conversacion, $mlId, $esNegocio ? 'negocio' : 'comprador', $texto, $fecha, $adjuntos);

            if ($creado) {
                $creados[] = $creado;
            }

            $tocadas[$conversacion->id] = $conversacion;
        }

        foreach ($tocadas as $conversacion) {
            $conversacion->recalcularEstado();
            $conversacion->save();
        }

        return $creados;
    }

    /**
     * Vincula la orden (puede sincronizarse después de que ya existía la conversación: el webhook de
     * mensaje no espera al cron de órdenes) y toma el comprador de la orden — con la mensajería
     * mediada por el agente de ML el `from` del mensaje es el ID del agente, no el del comprador.
     */
    public function completarDatosDeOrden(MercadoLibreConversacion $conversacion): void
    {
        $orden = $conversacion->ml_orden_id ? $conversacion->orden : $conversacion->ordenesDelPack()->first();

        if (! $orden instanceof MercadoLibreOrden) {
            return;
        }

        if (! $conversacion->ml_orden_id) {
            $conversacion->ml_orden_id = $orden->id;
        }

        if ($orden->comprador_ml_id && $conversacion->comprador_ml_id !== $orden->comprador_ml_id) {
            $conversacion->comprador_ml_id = $orden->comprador_ml_id;
        }

        if (! $conversacion->comprador_nickname) {
            $nombre = trim((string) $orden->comprador_nombre);
            $apodo = trim((string) $orden->comprador_apodo);
            $conversacion->comprador_nickname = $nombre !== '' && $apodo !== '' && $nombre !== $apodo
                ? "{$nombre} ({$apodo})"
                : ($nombre !== '' ? $nombre : ($apodo !== '' ? $apodo : null));
        }

        if ($conversacion->isDirty()) {
            $conversacion->save();
        }
    }

    /** Apodo público del usuario de ML (`GET /users/{id}`), una vez por usuario. */
    private function apodoUsuario(string $usuarioId): ?string
    {
        if (array_key_exists($usuarioId, $this->apodos)) {
            return $this->apodos[$usuarioId];
        }

        $respuesta = $this->cliente->obtener('mensajeria_usuario', "/users/{$usuarioId}");
        $apodo = $respuesta->fallo() ? null : ($respuesta->datos['nickname'] ?? null);

        return $this->apodos[$usuarioId] = is_string($apodo) && $apodo !== '' ? $apodo : null;
    }

    /** El comprador es quien NO es la cuenta conectada (vendedor) — más confiable que asumir "from". */
    private function compradorId(array $mensaje, string $miMlUserId): string
    {
        $fromId = (string) ($mensaje['from']['user_id'] ?? '');
        $toId = (string) ($mensaje['to']['user_id'] ?? '');

        if ($fromId !== '' && $fromId !== $miMlUserId) {
            return $fromId;
        }

        return $toId;
    }

    /**
     * Mercado Libre también avisa de los mensajes de las COMPRAS de la cuenta: si el vendedor del pack
     * es otra cuenta, el negocio es el comprador (caso real del 16/12/2026). Devuelve ese vendedor.
     */
    private function vendedorAjeno(array $mensaje, string $miMlUserId): ?string
    {
        foreach ($mensaje['message_resources'] ?? [] as $recurso) {
            if (($recurso['name'] ?? null) === 'sellers' && ! empty($recurso['id'])) {
                return $miMlUserId !== '' && (string) $recurso['id'] !== $miMlUserId ? (string) $recurso['id'] : null;
            }
        }

        return null;
    }

    private function conversacionDeCompra(string $packId, string $vendedorId): MercadoLibreConversacion
    {
        $conversacion = MercadoLibreConversacion::where('pack_id_ml', $packId)
            ->whereIn('tipo', [MercadoLibreConversacion::COMPRA, 'post_venta'])->orderBy('tipo')->first()
            ?? new MercadoLibreConversacion(['pack_id_ml' => $packId, 'estado' => 'pendiente']);

        // Se había guardado como venta: lo que el bot decidió creyendo que era un comprador no vale.
        if ($conversacion->exists && ! $conversacion->esCompra()) {
            $conversacion->sugerencias()->whereNull('reemplazada_en')->update(['reemplazada_en' => now()]);
            $conversacion->gestiones()->abiertas()->update(['estado' => MercadoLibreGestion::DESCARTADA, 'cerrada_en' => now()]);
        }

        if (! $conversacion->exists || ! $conversacion->esCompra() || ! $conversacion->comprador_nickname) {
            $conversacion->fill([
                'tipo' => MercadoLibreConversacion::COMPRA,
                'comprador_ml_id' => $vendedorId,
                'comprador_nickname' => $this->apodoUsuario($vendedorId),
            ])->save();
        }

        return $conversacion;
    }

    /** `message_resources` trae el pack/orden asociado (shape "con header"); `resource_id` en el shape viejo. */
    private function resolverPackId(array $mensaje): ?string
    {
        foreach ($mensaje['message_resources'] ?? [] as $recurso) {
            if (($recurso['name'] ?? null) === 'packs') {
                return (string) $recurso['id'];
            }
        }

        return isset($mensaje['resource_id']) ? (string) $mensaje['resource_id'] : null;
    }

    /**
     * Datos de los adjuntos de un mensaje crudo de ML (spec 127, R10): `filename` es el id con el que
     * se pide el archivo. Sin él no hay nada que mostrar.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function adjuntos(array $mensaje): ?array
    {
        $crudos = ($mensaje['message_attachments'] ?? null) ?: ($mensaje['attachments'] ?? null);
        $adjuntos = [];

        foreach (is_array($crudos) ? $crudos : [] as $a) {
            if (! is_array($a) || empty($a['filename'])) {
                continue;
            }
            $adjuntos[] = [
                'id' => (string) $a['filename'],
                'nombre' => mb_substr((string) ($a['original_filename'] ?? $a['filename']), 0, 200),
                'tipo' => (string) ($a['type'] ?? ''),
                'tamano' => (int) ($a['size'] ?? 0),
                'peligroso' => (bool) ($a['potential_security_threat'] ?? false),
            ];
        }

        return $adjuntos ?: null;
    }

    /** Crea el mensaje si no existe; no toca la conversación (el estado se recalcula al final). */
    private function crearMensaje(MercadoLibreConversacion $conversacion, string $mlId, string $origen, string $texto, ?string $fecha, ?array $adjuntos = null): ?MercadoLibreMensaje
    {
        if ($existente = MercadoLibreMensaje::where('ml_id', $mlId)->first()) {
            // Guardado antes de la spec 127: al reimportar se completan sus adjuntos (FR-028).
            if ($adjuntos && ! $existente->adjuntos) {
                $existente->adjuntos = $adjuntos;
            }
            // La fecha que vale es la de Mercado Libre: de ella depende quién habló último.
            $enviadoEn = $fecha ? Carbon::parse($fecha)->utc()->startOfSecond() : null;
            if ($enviadoEn && ! $existente->enviado_en?->equalTo($enviadoEn)) {
                $existente->enviado_en = $enviadoEn;
            }
            if ($existente->isDirty()) {
                $existente->save();
            }

            return null; // Ya registrado (reintento o re-notificación) — FR-004.
        }

        if (! $conversacion->exists) {
            $conversacion->save();
        }

        try {
            return MercadoLibreMensaje::create([
                'ml_conversacion_id' => $conversacion->id,
                'ml_id' => $mlId,
                'origen' => $origen,
                'texto' => $texto,
                'adjuntos' => $adjuntos,
                'enviado_en' => $fecha ? Carbon::parse($fecha)->utc() : now(),
            ]);
        } catch (QueryException $e) {
            return null; // Colisión de reintento casi simultáneo contra el índice único de ml_id — FR-004.
        }
    }
}
