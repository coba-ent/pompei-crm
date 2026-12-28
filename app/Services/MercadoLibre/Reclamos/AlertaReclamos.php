<?php

namespace App\Services\MercadoLibre\Reclamos;

use App\Models\Integraciones\MercadoLibreReclamo;
use Illuminate\Support\Facades\DB;

/**
 * Spec 134, research R7 — el ícono de reclamos de la barra superior. Es una tarea pendiente, no una novedad: el
 * número son los reclamos que esperan a Pompei y no baja con "visto" (FR-010). Lo que sí se marca como visto es lo
 * nuevo de cada reclamo, por usuario, con claves `reclamo:{id}:{novedad}` en `notificaciones_leidas`.
 */
class AlertaReclamos
{
    public const PREFIJO = 'reclamo:';

    /** @return array{cantidad: int, nuevos: int, items: list<array<string, mixed>>} */
    public function para(int $usuarioId): array
    {
        $reclamos = MercadoLibreReclamo::esperanAPompei()->urgencia()->with(['orden.items', 'conversacion'])->get();
        $claves = $reclamos->mapWithKeys(fn (MercadoLibreReclamo $r) => [$r->id => self::clave($r)]);
        $vistas = DB::table('notificaciones_leidas')->where('user_id', $usuarioId)
            ->whereIn('clave', $claves->values())->pluck('clave')->flip();

        $items = $reclamos->map(fn (MercadoLibreReclamo $r) => [
            'id' => $r->id,
            'clave' => $claves[$r->id],
            'nuevo' => ! $vistas->has($claves[$r->id]),
            'comprador' => $r->orden?->comprador_apodo ?: $r->conversacion?->comprador_nickname ?: ($r->comprador_ml_id ?: 'Comprador'),
            'producto' => $r->orden?->items->first()?->titulo,
            'tipo' => $r->textoTipo(),
            'motivo' => $r->textoMotivo(),
            'etapa' => $r->textoEtapa(),
            'titulo' => $r->titulo,
            'vence_en' => ($r->accion_obligatoria_vence_en ?? $r->vence_en)?->toIso8601String(),
            'obligatoria' => (bool) $r->accion_obligatoria,
            'reputacion' => $r->afecta_reputacion === 'affected' ? 'Afecta la reputación' : ($r->con_incentivo ? 'Contestá en 48 h para no afectar la reputación' : null),
            'url' => route('mensajeria.index', ['reclamo' => $r->id]),
        ])->values();

        return ['cantidad' => $items->count(), 'nuevos' => $items->where('nuevo', true)->count(), 'items' => $items->all()];
    }

    /** @param  list<string>  $claves  las que la persona tenía a la vista */
    public function marcarVistas(int $usuarioId, array $claves): void
    {
        $vigentes = MercadoLibreReclamo::esperanAPompei()->get()->map(fn ($r) => self::clave($r))->all();

        $this->limpiar($usuarioId, $vigentes);

        foreach (array_intersect(array_unique($claves), $vigentes) as $clave) {
            DB::table('notificaciones_leidas')->updateOrInsert(['user_id' => $usuarioId, 'clave' => $clave], ['leida_en' => now()]);
        }
    }

    /** Abrir la ficha es haber visto lo nuevo de ese reclamo (también si no espera a Pompei: no molesta). */
    public function marcarVistoReclamo(int $usuarioId, MercadoLibreReclamo $reclamo): void
    {
        DB::table('notificaciones_leidas')->updateOrInsert(['user_id' => $usuarioId, 'clave' => self::clave($reclamo)], ['leida_en' => now()]);
    }

    public static function clave(MercadoLibreReclamo $reclamo): string
    {
        return self::PREFIJO.$reclamo->id.':'.($reclamo->novedad_en?->getTimestamp() ?? 0);
    }

    /** Las marcas de novedades ya superadas o de reclamos que dejaron de esperar a Pompei no sirven más. */
    private function limpiar(int $usuarioId, array $vigentes): void
    {
        DB::table('notificaciones_leidas')->where('user_id', $usuarioId)->where('clave', 'like', self::PREFIJO.'%')
            ->when($vigentes !== [], fn ($q) => $q->whereNotIn('clave', $vigentes))->delete();
    }
}
