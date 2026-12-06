<?php

namespace App\Services\Arca;

use App\Models\Venta;
use App\Services\Arca\Excepciones\ArcaNoDisponibleException;
use App\Services\Arca\Excepciones\ArcaRechazoException;
use Illuminate\Support\Collection;

/**
 * Envío masivo de Ventas a ARCA (spec 109).
 *
 * Orquestador: **no** arma payloads fiscales ni habla con ARCA directamente — delega cada Venta en
 * `EnvioArcaVenta`, el mismo servicio que usa el envío individual, para que los dos caminos no
 * puedan divergir (FR-028).
 *
 * Tres reglas de este servicio son barreras fiscales, no detalles de implementación:
 *
 * 1. **Secuencial** (FR-024a): una solicitud a ARCA por vez. La numeración de comprobantes que
 *    asigna ARCA es correlativa por punto de venta; la concurrencia la expondría a condiciones de
 *    carrera, además del riesgo de que el organismo rechace solicitudes simultáneas.
 * 2. **Reevaluación previa** (FR-027): la elegibilidad se reconsulta sobre el modelo fresco
 *    inmediatamente antes de emitir. Una Venta que obtuvo CAE mientras el lote corría se omite.
 *    Es la barrera contra la doble emisión ante el fisco (incidente 14/08/2026, Venta 24447).
 * 3. **Elegibilidad sólo vía `enviable()`** (que parte de `puedeEnviarseAArca()`): nunca un `whereHas` propio sobre
 *    `comprobantes_fiscales`. Una consulta ad-hoc que ignore el orden del comprobante vigente
 *    reintroduce ese mismo incidente, multiplicado por el tamaño del lote.
 */
class EnvioMasivoVentas
{
    /**
     * Ventas por tanda. A ~1-3s por solicitud a ARCA, 10 cierran en ~10-30s: es el punto donde el
     * avance sigue siendo perceptible (SC-006) sin multiplicar round-trips. Si en uso real resultara
     * insuficiente, bajar a 5 — el front lee este valor del endpoint de previsualización.
     */
    public const TAMANO_TANDA = 10;

    public function __construct(
        private readonly EnvioArcaVenta $envioArcaVenta,
    ) {}

    /**
     * Separa las Ventas seleccionadas en enviables y omitidas (FR-011).
     *
     * Las enviables salen ordenadas por **fecha de emisión y después id**: ARCA no autoriza un
     * comprobante con fecha anterior al último ya autorizado del mismo punto de venta y tipo (error
     * 10016). Si el lote mandara primero una Venta del 15 y después una del 12, la del 12 rebotaría
     * sólo por el orden del envío.
     *
     * @param  array<int>  $ids
     * @return array{enviables: Collection<int, Venta>, omitidas: Collection<int, array<string, mixed>>}
     */
    public function clasificar(array $ids): array
    {
        $ventas = Venta::with(['cliente:id,nombre', 'comprobanteFiscal'])
            ->whereIn('id', $ids)
            ->orderBy('fecha_emision')
            ->orderBy('id')
            ->get();

        $enviables = $ventas->filter(fn (Venta $venta) => $this->enviable($venta))->values();

        $omitidas = $ventas
            ->reject(fn (Venta $venta) => $this->enviable($venta))
            ->map(fn (Venta $venta) => [
                'id' => $venta->id,
                'comprobante' => $venta->nro_comprobante,
                'fecha' => optional($venta->fecha_emision)->format('d/m/Y'),
                'cliente' => $venta->cliente?->nombre ?? 'Sin cliente',
                'total' => (float) $venta->total,
                'motivo' => $this->motivoOmision($venta),
            ])
            ->values();

        // Un id seleccionado que ya no existe (otra persona la eliminó mientras se armaba la
        // selección) también se informa: el usuario tiene que ver el destino de TODAS las que marcó.
        foreach (array_diff($ids, $ventas->pluck('id')->all()) as $idInexistente) {
            $omitidas->push([
                'id' => (int) $idInexistente, 'comprobante' => null, 'fecha' => null,
                'cliente' => '—', 'total' => null, 'motivo' => 'La Venta ya no existe.',
            ]);
        }

        return ['enviables' => $enviables, 'omitidas' => $omitidas];
    }

    /**
     * Elegibilidad para el envío MASIVO: la del envío individual (`puedeEnviarseAArca()`, FR-028)
     * más dos exclusiones propias del lote.
     *
     * Las Ventas importadas de Contagram (`legacy_id`) y las marcadas `sin_comprobante_fiscal` no
     * entran nunca: su facturación quedó resuelta (o descartada) en Contagram, y muchas no tienen
     * su comprobante fiscal cargado en el CRM, así que `puedeEnviarseAArca()` las ve "sin facturar".
     * En la base son ~15.700. Un "Seleccionar todas" sin filtro las metería en el lote y emitiría
     * facturas nuevas por ventas de años atrás. De a una, desde el menú de la fila, se puede seguir
     * haciendo a propósito; en masa, no.
     */
    public function enviable(Venta $venta): bool
    {
        return $venta->legacy_id === null
            && ! $venta->sin_comprobante_fiscal
            && $venta->puedeEnviarseAArca();
    }

    /**
     * Por qué una Venta no es enviable. Se evalúa en el mismo orden que `enviable()` para que el
     * motivo que se le muestra al usuario sea la causa real y no una consecuencia.
     */
    public function motivoOmision(Venta $venta): string
    {
        if ($venta->estaFacturada()) {
            return 'Ya tiene CAE aprobado de ARCA.';
        }

        if ($venta->legacy_id !== null || $venta->sin_comprobante_fiscal) {
            return 'Venta importada de Contagram: su facturación se hizo (o no) en Contagram. No se envía en masa.';
        }

        if (! in_array($venta->tipo_comprobante, ['A', 'B', 'C'], true)) {
            return 'El tipo de comprobante no es fiscal, así que no corresponde enviarla a ARCA.';
        }

        return 'La Facturación Electrónica está desactivada.';
    }

    /**
     * Procesa una tanda, **de a una Venta por vez** (FR-024a).
     *
     * Un rechazo de ARCA es el desenlace de esa Venta y el bucle continúa (FR-021). Una caída del
     * servicio corta la tanda: las restantes salen como `no_enviada` y el llamador detiene el
     * encadenado (FR-023), porque seguir insistiendo contra un servicio caído no agrega información.
     *
     * @param  array<int>  $ids
     * @return array{resultados: array<int, ResultadoEnvio>, arca_no_disponible: bool, mensaje: ?string}
     */
    public function procesarTanda(array $ids): array
    {
        $resultados = [];
        $arcaNoDisponible = false;
        $mensajeCorte = null;

        foreach ($ids as $id) {
            if ($arcaNoDisponible) {
                $resultados[] = ResultadoEnvio::noEnviada($id, 'No se envió: ARCA dejó de responder.');

                continue;
            }

            // Se recarga la Venta desde la base en cada iteración a propósito: el estado pudo cambiar
            // desde que se armó la selección, y decidir con datos viejos es lo que habilita emitir
            // dos veces la misma factura (FR-027).
            $venta = Venta::with(['cliente:id,nombre', 'comprobanteFiscal'])->find($id);

            if (! $venta) {
                $resultados[] = ResultadoEnvio::omitida($id, 'La Venta ya no existe.');

                continue;
            }

            if (! $this->enviable($venta)) {
                $resultados[] = ResultadoEnvio::omitida($venta->id, $this->motivoOmision($venta));

                continue;
            }

            try {
                $resultados[] = $this->envioArcaVenta->enviar($venta);
            } catch (ArcaRechazoException $e) {
                // `EnvioArcaVenta` ya traduce el rechazo a un ResultadoEnvio, así que en condiciones
                // normales no llega acá. Se captura igual a propósito: un rechazo es el desenlace de
                // UNA Venta y jamás debe cortar el lote (FR-021). Depender de que el colaborador
                // nunca propague la excepción es un contrato demasiado frágil para código que emite
                // comprobantes fiscales.
                $resultados[] = ResultadoEnvio::rechazado($venta->id, $e->getMessage());
            } catch (ArcaNoDisponibleException $e) {
                $arcaNoDisponible = true;
                $mensajeCorte = $e->getMessage();
                $resultados[] = ResultadoEnvio::noEnviada($venta->id, 'No se envió: ARCA dejó de responder.');
            }
        }

        return [
            'resultados' => $resultados,
            'arca_no_disponible' => $arcaNoDisponible,
            'mensaje' => $arcaNoDisponible
                ? ($mensajeCorte ?: 'ARCA no está disponible en este momento. Se detuvo el envío.')
                : null,
        ];
    }
}
