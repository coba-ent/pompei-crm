<?php

namespace App\Http\Controllers\Seguimientos;

use App\Enums\Whatsapp\UsoPlantilla;
use App\Http\Controllers\Controller;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Models\Seguimientos\SeguimientoConfiguracion;
use App\Services\Seguimientos\ConfiguracionSeguimientos;
use App\Services\Seguimientos\PresentadorSeguimiento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Spec 118 — US5: regla de presupuestos, ventana horaria y tope diario (sólo Admin). */
class SeguimientoConfiguracionController extends Controller
{
    public function mostrar(): JsonResponse
    {
        $c = SeguimientoConfiguracion::actual();

        return response()->json([
            'regla_activa' => $c->regla_activa,
            'regla_dias' => $c->regla_dias,
            'regla_importe_minimo' => $c->regla_importe_minimo !== null ? (float) $c->regla_importe_minimo : null,
            'regla_activada_en' => PresentadorSeguimiento::fecha($c->regla_activada_en),
            'ventana_desde' => substr((string) $c->ventana_desde, 0, 5),
            'ventana_hasta' => substr((string) $c->ventana_hasta, 0, 5),
            'ventana_dias' => array_map('intval', $c->ventana_dias ?? []),
            'tope_diario' => $c->tope_diario,
            'usos' => collect([UsoPlantilla::SeguimientoPresupuesto, UsoPlantilla::RecordatorioRecambio])->map(function (UsoPlantilla $uso) {
                $a = WhatsappUsoPlantilla::para($uso);
                $motivo = $a->exists ? $a->motivoNoListo() : 'No hay una plantilla asignada.';

                return [
                    'uso' => $uso->value,
                    'etiqueta' => $uso->etiqueta(),
                    'listo' => $motivo === null,
                    'motivo' => $motivo,
                    'plantilla' => $a->plantilla?->nombre,
                    'categoria' => $a->plantilla?->categoria,
                ];
            })->values(),
        ]);
    }

    public function guardar(Request $request, ConfiguracionSeguimientos $servicio): JsonResponse
    {
        $datos = $request->validate([
            'regla_activa' => ['required', 'boolean'],
            'regla_dias' => ['required', 'integer', 'between:1,90'],
            'regla_importe_minimo' => ['nullable', 'numeric', 'min:0'],
            'ventana_desde' => ['required', 'date_format:H:i'],
            'ventana_hasta' => ['required', 'date_format:H:i', 'after:ventana_desde'],
            'ventana_dias' => ['required', 'array', 'min:1'],
            'ventana_dias.*' => ['integer', 'between:1,7'],
            'tope_diario' => ['required', 'integer', 'between:1,2000'],
        ], [
            'ventana_hasta.after' => 'La hora "hasta" tiene que ser posterior a "desde".',
            'ventana_dias.required' => 'Elegí al menos un día de envío.',
        ], [
            'regla_dias' => 'días', 'regla_importe_minimo' => 'importe mínimo', 'ventana_desde' => 'desde',
            'ventana_hasta' => 'hasta', 'ventana_dias' => 'días de envío', 'tope_diario' => 'tope diario',
        ]);

        $datos['regla_activa'] = $request->boolean('regla_activa');
        $datos['ventana_desde'] .= ':00';
        $datos['ventana_hasta'] .= ':00';
        $datos['ventana_dias'] = array_values(array_unique(array_map('intval', $datos['ventana_dias'])));
        sort($datos['ventana_dias']);

        $servicio->guardar($datos, $request->user()->id);

        return response()->json(['ok' => true, 'mensaje' => 'Configuración de Seguimientos guardada.']);
    }
}
