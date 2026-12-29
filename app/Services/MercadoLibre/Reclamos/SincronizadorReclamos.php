<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Integraciones\MercadoLibreReclamo;
use App\Models\Integraciones\MercadoLibreReclamoMensaje;
use App\Jobs\EvaluarPrimerContactoReclamo;
use App\Services\MercadoLibre\ClienteMercadoLibre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Spec 134, research R1–R3 — trae y actualiza los reclamos de Mercado Libre en que Pompei es la parte reclamada.
 * Sólo lee. Si Mercado Libre falla, no toca lo guardado: un error nunca cierra ni destraba un reclamo (FR-006).
 */
class SincronizadorReclamos
{
    /** Clave de la última corrida completa; con margen, porque `last_updated` puede llegar un poco tarde. */
    public const CLAVE_ULTIMA_CORRIDA = 'ml_reclamos:ultima_corrida';

    private const MARGEN_MINUTOS = 15;

    private const DIAS_CARGA_INICIAL = 90;

    private const POR_PAGINA = 100;

    /** Tope de páginas por búsqueda: muy por encima del volumen real (~25 reclamos por mes). */
    private const MAX_PAGINAS = 20;

    /** La ficha vuelve a leer si la última lectura tiene más que esto (FR-005). */
    public const VIGENCIA_MINUTOS = 2;

    /** Hash de un mensaje enviado desde el CRM que todavía no se pudo releer de Mercado Libre. */
    public const PREFIJO_PROPIO = 'crm:';

    private array $resumen = ['nuevos' => 0, 'actualizados' => 0, 'cerrados' => 0, 'errores' => 0];

    public function __construct(private readonly ClienteMercadoLibre $cliente) {}

    /** @return array{nuevos: int, actualizados: int, cerrados: int, errores: int} */
    public function sincronizar(bool $inicial = false): array
    {
        $this->resumen = ['nuevos' => 0, 'actualizados' => 0, 'cerrados' => 0, 'errores' => 0];
        $vendedor = (string) MercadoLibreCuenta::conectada()->value('ml_user_id');

        if ($vendedor === '') {
            $this->resumen['errores']++;

            return $this->resumen;
        }

        $base = ['players.user_id' => $vendedor, 'players.role' => 'respondent'];
        $comienzo = now();

        $abiertos = $this->buscar($base + ['status' => 'opened']);
        $desde = $inicial
            ? ['range' => 'date_created:after:'.$this->fechaMl(now()->subDays(self::DIAS_CARGA_INICIAL))]
            : ['range' => 'last_updated:after:'.$this->fechaMl($this->ultimaCorrida()->subMinutes(self::MARGEN_MINUTOS))];
        // Los abiertos ya vinieron arriba: acá los cerrados. Sin `status` Mercado Libre contesta 400 "at least one
        // filter parameter must be provided" (comprobado en producción el 28/12/2026: `players.*` y `range` no cuentan).
        $recientes = $this->buscar($base + ['status' => MercadoLibreReclamo::CERRADO] + $desde + ['sort' => 'last_updated:desc']);

        $vistos = [];
        foreach (array_merge($abiertos ?? [], $recientes ?? []) as $datos) {
            $id = (int) ($datos['id'] ?? 0);
            if ($id && ! isset($vistos[$id])) {
                $vistos[$id] = true;
                $this->procesar($datos);
            }
        }

        // Los que el CRM tenía abiertos y ya no figuran: se leen uno por uno para registrar el cierre. Sólo si la
        // lista de abiertos llegó entera; con una lista a medias se cerrarían reclamos vivos.
        if ($abiertos !== null) {
            MercadoLibreReclamo::abiertos()->whereNotIn('ml_claim_id', array_keys($vistos) ?: [0])
                ->each(fn (MercadoLibreReclamo $r) => $this->releer($r));
        }

        if ($abiertos !== null && $recientes !== null) {
            Cache::forever(self::CLAVE_ULTIMA_CORRIDA, $comienzo->toIso8601String());
        }

        return $this->resumen;
    }

    /** Vuelve a leer un reclamo completo (ficha, cierre, después de contestar). */
    public function releer(MercadoLibreReclamo $reclamo): bool
    {
        $r = $this->cliente->obtener('reclamo_leer', "/post-purchase/v1/claims/{$reclamo->ml_claim_id}");

        if ($r->fallo() || empty($r->datos['id'])) {
            $this->resumen['errores']++;

            return false;
        }

        $this->procesar($r->datos);

        return true;
    }

    /** Spec 136: aviso de Mercado Libre (webhook `claims`): lee el reclamo por su número, lo crea si es nuevo. */
    public function releerPorId(int $claimId): bool
    {
        $r = $this->cliente->obtener('reclamo_leer', "/post-purchase/v1/claims/{$claimId}");

        if ($r->fallo() || empty($r->datos['id'])) {
            return false;
        }

        $this->procesar($r->datos);

        return true;
    }

    public function vigente(MercadoLibreReclamo $reclamo): bool
    {
        return $reclamo->sincronizado_en && $reclamo->sincronizado_en->gt(now()->subMinutes(self::VIGENCIA_MINUTOS));
    }

    /** @return list<array<string, mixed>>|null null si alguna página falló */
    private function buscar(array $filtros): ?array
    {
        $todos = [];

        for ($pagina = 0; $pagina < self::MAX_PAGINAS; $pagina++) {
            $r = $this->cliente->obtener('reclamos_buscar', '/post-purchase/v1/claims/search', $filtros + [
                'limit' => self::POR_PAGINA, 'offset' => $pagina * self::POR_PAGINA,
            ]);

            if ($r->fallo()) {
                $this->resumen['errores']++;

                return null;
            }

            $datos = $r->datos['data'] ?? [];
            $todos = array_merge($todos, $datos);
            $total = (int) ($r->datos['paging']['total'] ?? 0);

            if (count($datos) < self::POR_PAGINA || count($todos) >= $total) {
                break;
            }
        }

        return $todos;
    }

    private function procesar(array $c): void
    {
        try {
            $reclamo = MercadoLibreReclamo::firstOrNew(['ml_claim_id' => (int) $c['id']]);
            $nuevo = ! $reclamo->exists;
            $antes = ['etapa' => $reclamo->etapa, 'responsable' => $reclamo->responsable_accion, 'estado' => $reclamo->estado];
            $actualizado = $this->fecha($c['last_updated'] ?? null);
            $cambio = $nuevo || ! $reclamo->actualizado_ml_en || ! $actualizado || ! $reclamo->actualizado_ml_en->equalTo($actualizado);

            $pompei = collect($c['players'] ?? [])->firstWhere('role', 'respondent') ?? [];
            $comprador = collect($c['players'] ?? [])->firstWhere('role', 'complainant') ?? [];
            $acciones = collect($pompei['available_actions'] ?? [])
                ->map(fn ($a) => ['action' => $a['action'] ?? null, 'mandatory' => (bool) ($a['mandatory'] ?? false), 'due_date' => $a['due_date'] ?? null])
                ->filter(fn ($a) => $a['action'])->values();
            $obligatoria = $acciones->firstWhere('mandatory', true);
            $resolucion = $c['resolution'] ?? null;

            $reclamo->fill([
                'tipo' => (string) ($c['type'] ?? 'mediations'),
                'etapa' => $c['stage'] ?? null,
                'estado' => (string) ($c['status'] ?? MercadoLibreReclamo::ABIERTO),
                'motivo_id' => $c['reason_id'] ?? null,
                'recurso' => $c['resource'] ?? null,
                'recurso_id_ml' => isset($c['resource_id']) ? (int) $c['resource_id'] : null,
                'comprador_ml_id' => isset($comprador['user_id']) ? (string) $comprador['user_id'] : $reclamo->comprador_ml_id,
                'acciones' => $acciones->all(),
                'accion_obligatoria' => $obligatoria['action'] ?? null,
                'accion_obligatoria_vence_en' => $this->fecha($obligatoria['due_date'] ?? null),
                'resolucion' => $resolucion ? array_intersect_key($resolucion, array_flip(['reason', 'closed_by', 'benefited', 'applied_coverage', 'date_created'])) : null,
                'abierto_en' => $this->fecha($c['date_created'] ?? null) ?? $reclamo->abierto_en ?? now(),
                'cerrado_en' => ($c['status'] ?? null) === MercadoLibreReclamo::CERRADO ? ($this->fecha($resolucion['date_created'] ?? null) ?? $actualizado ?? now()) : null,
                'actualizado_ml_en' => $actualizado,
            ]);

            $this->vincular($reclamo);

            if (! $reclamo->motivo_texto && $reclamo->motivo_id) {
                $motivo = $this->cliente->obtener('reclamo_motivo', "/post-purchase/v1/claims/reasons/{$reclamo->motivo_id}");
                $reclamo->motivo_texto = $motivo->fallo() ? null : (mb_substr((string) ($motivo->datos['detail'] ?? ''), 0, 255) ?: null);
            }

            $mensajesNuevos = false;
            if ($cambio || $reclamo->abierto()) {
                $mensajesNuevos = $this->leerDetalles($reclamo);
            }

            $reclamo->espera_a_pompei = ReglaEsperaAPompei::espera($reclamo);
            $reclamo->grupo = GruposReclamo::de($reclamo); // spec 136

            $reabierto = $antes['estado'] === MercadoLibreReclamo::CERRADO && $reclamo->abierto();
            if ($nuevo || $mensajesNuevos || $reabierto || $antes['etapa'] !== $reclamo->etapa || $antes['responsable'] !== $reclamo->responsable_accion) {
                $reclamo->novedad_en = now();
            }

            $reclamo->save();
            $this->guardarMensajesPendientes($reclamo);

            // Spec 136: el primer contacto del bot se evalúa una sola vez por reclamo abierto (el job relee y decide).
            if (PrimerContactoReclamo::candidato($reclamo)) {
                EvaluarPrimerContactoReclamo::dispatch($reclamo->id)->afterCommit();
            }

            if ($nuevo) {
                $this->resumen['nuevos']++;
            } elseif ($antes['estado'] === MercadoLibreReclamo::ABIERTO && ! $reclamo->abierto()) {
                $this->resumen['cerrados']++;
            } elseif ($cambio) {
                $this->resumen['actualizados']++;
            }
        } catch (Throwable $e) {
            $this->resumen['errores']++;
            Log::warning('[reclamos-ml] no se pudo procesar un reclamo', ['claim' => $c['id'] ?? null, 'error' => $e->getMessage()]);
        }
    }

    /** Detalle, reputación, devolución y mensajes. Lo que falla deja lo que había. @return bool hubo mensajes nuevos del comprador o del mediador */
    private function leerDetalles(MercadoLibreReclamo $reclamo): bool
    {
        $id = $reclamo->ml_claim_id;
        $todoBien = true;

        $d = $this->cliente->obtener('reclamo_detalle', "/post-purchase/v1/claims/{$id}/detail");
        if ($d->exito) {
            $reclamo->fill([
                'responsable_accion' => $d->datos['action_responsible'] ?? null,
                'vence_en' => $this->fecha($d->datos['due_date'] ?? null),
                'titulo' => isset($d->datos['title']) ? mb_substr((string) $d->datos['title'], 0, 255) : null,
                'descripcion' => $d->datos['description'] ?? null,
                'problema' => isset($d->datos['problem']) ? mb_substr((string) $d->datos['problem'], 0, 255) : null,
            ]);
        } else {
            $todoBien = false;
        }

        $rep = $this->cliente->obtener('reclamo_reputacion', "/post-purchase/v1/claims/{$id}/affects-reputation");
        if ($rep->exito) {
            $reclamo->afecta_reputacion = $rep->datos['affects_reputation'] ?? null;
            $reclamo->con_incentivo = (bool) ($rep->datos['has_incentive'] ?? false);
        } else {
            $todoBien = false;
        }

        if ($reclamo->tipo === 'returns') {
            $dev = $this->cliente->obtener('reclamo_devolucion', "/post-purchase/v2/claims/{$id}/returns");
            if ($dev->exito) {
                $reclamo->devolucion_estado = $dev->datos['status'] ?? null;
            }
        }

        $nuevos = false;
        $m = $this->cliente->obtener('reclamo_mensajes', "/post-purchase/v1/claims/{$id}/messages");
        if ($m->exito) {
            $lista = array_is_list($m->datos) ? $m->datos : ($m->datos['data'] ?? []);
            $this->pendientes = [];
            foreach ($lista as $mensaje) {
                $this->pendientes[] = $mensaje;
                $hash = $this->hash($id, $mensaje);
                if ($reclamo->exists && MercadoLibreReclamoMensaje::where('hash', $hash)->exists()) {
                    continue;
                }
                if (in_array($mensaje['sender_role'] ?? null, ['complainant', 'mediator'], true)) {
                    $nuevos = true;
                }
            }
        } else {
            $todoBien = false;
        }

        if ($todoBien) {
            $reclamo->sincronizado_en = now();
        }

        return $nuevos;
    }

    /** @var list<array<string, mixed>> mensajes leídos que se guardan después de tener el id del reclamo */
    private array $pendientes = [];

    private function guardarMensajesPendientes(MercadoLibreReclamo $reclamo): void
    {
        foreach ($this->pendientes as $m) {
            // El que se mandó desde el CRM y no se pudo releer en el momento: toma el hash real, no se duplica.
            if (in_array($m['sender_role'] ?? null, ['respondent', 'seller'], true) && ! MercadoLibreReclamoMensaje::where('hash', $this->hash($reclamo->ml_claim_id, $m))->exists()) {
                MercadoLibreReclamoMensaje::where('ml_reclamo_id', $reclamo->id)->where('hash', 'like', self::PREFIJO_PROPIO.'%')
                    ->where('texto', $m['message'] ?? null)->orderBy('id')->limit(1)
                    ->update(['hash' => $this->hash($reclamo->ml_claim_id, $m)]);
            }
            MercadoLibreReclamoMensaje::firstOrCreate(['hash' => $this->hash($reclamo->ml_claim_id, $m)], [
                'ml_reclamo_id' => $reclamo->id,
                'remitente_rol' => (string) ($m['sender_role'] ?? 'complainant'),
                'destinatario_rol' => $m['receiver_role'] ?? null,
                'texto' => $m['message'] ?? null,
                'adjuntos' => collect($m['attachments'] ?? [])->map(fn ($a) => [
                    'filename' => $a['filename'] ?? null, 'original_filename' => $a['original_filename'] ?? null,
                    'size' => $a['size'] ?? null, 'type' => $a['type'] ?? null,
                ])->filter(fn ($a) => $a['filename'])->values()->all(),
                'etapa' => $m['stage'] ?? null,
                'estado' => $m['status'] ?? null,
                'moderacion' => $m['message_moderation']['status'] ?? null,
                'enviado_en' => $this->fecha($m['message_date'] ?? $m['date_created'] ?? null) ?? now(),
                'leido_en' => $this->fecha($m['date_read'] ?? null),
            ]);
        }
        $this->pendientes = [];
    }

    /** El `hash` de Mercado Libre, o uno armado para los mensajes viejos que no lo traen (research R5). */
    private function hash(int $claimId, array $m): string
    {
        return (string) ($m['hash'] ?? ($claimId.'_'.($m['message_date'] ?? $m['date_created'] ?? '').'_'.($m['sender_role'] ?? '').'_'.sha1((string) ($m['message'] ?? ''))));
    }

    /** Orden por el `resource_id` (orden o pack) y conversación por la orden (FR-007). */
    private function vincular(MercadoLibreReclamo $reclamo): void
    {
        $recurso = (string) $reclamo->recurso_id_ml;

        if ($recurso !== '' && ! $reclamo->ml_orden_id) {
            $reclamo->ml_orden_id = MercadoLibreOrden::where('ml_order_id', $recurso)->orWhere('ml_pack_id', $recurso)->value('id');
        }

        if (! $reclamo->ml_conversacion_id) {
            $orden = $reclamo->ml_orden_id ? MercadoLibreOrden::find($reclamo->ml_orden_id) : null;
            $packs = array_values(array_filter([$orden?->ml_pack_id, $orden?->ml_order_id, $recurso]));

            $reclamo->ml_conversacion_id = MercadoLibreConversacion::where('tipo', 'post_venta')
                ->where(fn ($q) => $q->when($orden, fn ($w) => $w->where('ml_orden_id', $orden->id))->orWhereIn('pack_id_ml', $packs ?: ['-']))
                ->orderByDesc('id')->value('id');
        }
    }

    private function ultimaCorrida(): CarbonImmutable
    {
        $guardada = Cache::get(self::CLAVE_ULTIMA_CORRIDA);

        return $guardada ? CarbonImmutable::parse($guardada) : CarbonImmutable::now()->subDay();
    }

    /** Formato que exige `range`: con milisegundos (si no, 400). */
    private function fechaMl($fecha): string
    {
        return CarbonImmutable::parse($fecha)->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i:s.vP');
    }

    /** Mercado Libre informa en -04:00: se guarda en UTC como todo el sistema (FR-026). */
    private function fecha(?string $iso): ?CarbonImmutable
    {
        if (! $iso) {
            return null;
        }

        try {
            return CarbonImmutable::parse($iso)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
