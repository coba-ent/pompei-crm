<?php

namespace App\Services\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Models\Seguimientos\Seguimiento;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Spec 118 — alta, cambios y cancelación de seguimientos.
 *
 * `clave_programado` (única nullable, research R5) vale `presupuesto:{id}` o
 * `recambio:{producto}:{cliente}` mientras el seguimiento ocupa su lugar (programado o enviando) y
 * null después: garantiza "uno programado" aun con el botón y la regla al mismo tiempo.
 */
class ProgramadorSeguimientos
{
    /**
     * @param  array<string, mixed>  $atributos  cliente_id, presupuesto_id|producto_recambio_id, venta_id, telefono, nombre_saludo, creado_por_id
     * @return Seguimiento|null null si ya había uno programado con la misma clave
     */
    public function programar(TipoSeguimiento $tipo, OrigenSeguimiento $origen, CarbonInterface $cuando, array $atributos): ?Seguimiento
    {
        $clave = $tipo === TipoSeguimiento::Presupuesto
            ? Seguimiento::clavePresupuesto((int) $atributos['presupuesto_id'])
            : Seguimiento::claveRecambio((int) $atributos['producto_recambio_id'], (int) $atributos['cliente_id']);

        try {
            return Seguimiento::create($atributos + [
                'tipo' => $tipo,
                'estado' => EstadoSeguimiento::Programado,
                'origen' => $origen,
                'programado_para' => $cuando,
                'clave_programado' => $clave,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'clave_programado') || str_contains(strtolower($e->getMessage()), 'unique')) {
                return null;
            }
            throw $e;
        }
    }

    public function programadoPara(string $clave): ?Seguimiento
    {
        return Seguimiento::query()->where('clave_programado', $clave)->first();
    }

    public function reprogramar(Seguimiento $seguimiento, CarbonInterface $cuando, ?int $usuarioId): bool
    {
        return Seguimiento::query()
            ->whereKey($seguimiento->id)
            ->where('estado', EstadoSeguimiento::Programado->value)
            ->update(['programado_para' => $cuando, 'actualizado_por_id' => $usuarioId, 'updated_at' => now()]) === 1;
    }

    /** Cancela si sigue programado. Devuelve false si ya había salido o cambiado de estado. */
    public function cancelar(Seguimiento $seguimiento, MotivoSeguimiento $motivo, ?int $usuarioId = null): bool
    {
        return $this->cerrar($seguimiento, EstadoSeguimiento::Cancelado, $motivo, null, $usuarioId);
    }

    public function omitir(Seguimiento $seguimiento, MotivoSeguimiento $motivo): bool
    {
        return $this->cerrar($seguimiento, EstadoSeguimiento::Omitido, $motivo);
    }

    /** Cancela todos los programados que cumplan la consulta (observer, desactivar regla, etc.). */
    public function cancelarTodos($query, MotivoSeguimiento $motivo, ?int $usuarioId = null): int
    {
        return $query->where('estado', EstadoSeguimiento::Programado->value)->update([
            'estado' => EstadoSeguimiento::Cancelado->value,
            'motivo' => $motivo->value,
            'clave_programado' => null,
            'actualizado_por_id' => $usuarioId,
            'updated_at' => now(),
        ]);
    }

    /**
     * Reintento (FR-034): un seguimiento nuevo vinculado al anterior, que queda como registro.
     *
     * @return Seguimiento|null null si ya hay otro programado con la misma clave
     */
    public function reintentar(Seguimiento $anterior, CarbonInterface $cuando, ?string $telefono, ?int $usuarioId): ?Seguimiento
    {
        return $this->programar($anterior->tipo, $anterior->origen, $cuando, [
            'cliente_id' => $anterior->cliente_id,
            'presupuesto_id' => $anterior->presupuesto_id,
            'producto_recambio_id' => $anterior->producto_recambio_id,
            'venta_id' => $anterior->venta_id,
            'telefono' => $telefono ?: $anterior->telefono,
            'nombre_saludo' => $anterior->nombre_saludo,
            'reintento_de_id' => $anterior->id,
            'creado_por_id' => $usuarioId,
        ]);
    }

    private function cerrar(Seguimiento $seguimiento, EstadoSeguimiento $estado, MotivoSeguimiento $motivo, ?string $detalle = null, ?int $usuarioId = null): bool
    {
        $ok = Seguimiento::query()
            ->whereKey($seguimiento->id)
            ->where('estado', EstadoSeguimiento::Programado->value)
            ->update([
                'estado' => $estado->value,
                'motivo' => $motivo->value,
                'motivo_detalle' => $detalle,
                'clave_programado' => null,
                'actualizado_por_id' => $usuarioId,
                'updated_at' => now(),
            ]) === 1;

        if ($ok) {
            $seguimiento->refresh();
        }

        return $ok;
    }
}
