<?php

namespace App\Services\MercadoLibre\Mensajeria;

use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Campanita de mensajes de Mercado Libre: una notificación por conversación pendiente reciente. Como las
 * de Monitoreo (spec 073), no se guardan: salen del estado vigente y sólo persiste el "leída" por
 * usuario. Se va sola al contestar, y un mensaje nuevo en la misma conversación la vuelve a dejar sin leer.
 */
class NotificacionesMensajes
{
    /** Prefijo de sus claves en `notificaciones_leidas`; Alertas no las toca. */
    public const PREFIJO = 'mensaje:';

    /** Lo más viejo no es novedad: se ve igual en la bandeja. */
    private const DIAS = 7;

    private const MAXIMO = 30;

    /** @return array{sinLeer: int, items: list<array<string, mixed>>} */
    public function para(int $usuarioId): array
    {
        $pendientes = $this->pendientes();
        $ultimos = $this->ultimosDelComprador($pendientes->modelKeys());
        $leidas = DB::table('notificaciones_leidas')->where('user_id', $usuarioId)
            ->whereIn('clave', $ultimos->map(fn ($m) => self::PREFIJO.$m->id)->values())->pluck('clave')->flip();

        $items = $pendientes->filter(fn ($c) => $ultimos->has($c->id))->map(function ($c) use ($ultimos, $leidas) {
            $m = $ultimos[$c->id];
            $clave = self::PREFIJO.$m->id;

            return [
                'clave' => $clave,
                'conversacion' => $c->id,
                'tipo' => $c->tipo,
                'comprador' => $c->comprador_nickname ?: $c->comprador_ml_id,
                'texto' => Str::limit(Str::squish((string) $m->texto), 120),
                'enviado_en' => $m->enviado_en?->toJSON(),
                'leida' => $leidas->has($clave),
            ];
        })->values();

        return ['sinLeer' => $items->where('leida', false)->count(), 'items' => $items->all()];
    }

    /** @param  list<string>  $claves  las que la persona tenía a la vista */
    public function leer(int $usuarioId, array $claves): void
    {
        $vigentes = $this->ultimosDelComprador($this->pendientes()->modelKeys())->map(fn ($m) => self::PREFIJO.$m->id)->values()->all();

        // Las de conversaciones ya contestadas no vuelven: se limpian acá, sin tarea aparte.
        DB::table('notificaciones_leidas')->where('user_id', $usuarioId)
            ->where('clave', 'like', self::PREFIJO.'%')->whereNotIn('clave', $vigentes)->delete();

        foreach (array_intersect(array_unique($claves), $vigentes) as $clave) {
            DB::table('notificaciones_leidas')->updateOrInsert(['user_id' => $usuarioId, 'clave' => $clave], ['leida_en' => now()]);
        }
    }

    /** Abrir la conversación es haberla visto. */
    public function leerConversacion(int $usuarioId, int $conversacionId): void
    {
        $ultimo = $this->ultimosDelComprador([$conversacionId])->first();

        $this->leer($usuarioId, $ultimo ? [self::PREFIJO.$ultimo->id] : []);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, MercadoLibreConversacion> */
    private function pendientes(): Collection
    {
        // Se mira la fecha del mensaje en Mercado Libre, así traer historial tampoco genera avisos.
        $desde = max(now()->subDays(self::DIAS), MercadoLibreConfiguracion::actual()->avisar_mensajes_desde);

        return MercadoLibreConversacion::pendientes()->where('ultimo_mensaje_en', '>=', $desde)
            ->orderByDesc('ultimo_mensaje_en')->limit(self::MAXIMO)
            ->get(['id', 'tipo', 'comprador_nickname', 'comprador_ml_id', 'ultimo_mensaje_en']);
    }

    /**
     * @param  list<int>  $conversaciones
     * @return Collection<int, MercadoLibreMensaje> por id de conversación
     */
    private function ultimosDelComprador(array $conversaciones): Collection
    {
        return MercadoLibreMensaje::whereIn('ml_conversacion_id', $conversaciones)->where('origen', 'comprador')
            ->orderBy('enviado_en')->orderBy('id')->get(['id', 'ml_conversacion_id', 'texto', 'enviado_en'])
            ->keyBy('ml_conversacion_id');
    }
}
