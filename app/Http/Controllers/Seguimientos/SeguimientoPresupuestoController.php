<?php

namespace App\Http\Controllers\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Http\Controllers\Controller;
use App\Models\Presupuesto;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Documentos\GeneradorPdf;
use App\Services\Seguimientos\Enviables\SeguimientoPresupuestoEnviable;
use App\Services\Seguimientos\PresentadorSeguimiento;
use App\Services\Seguimientos\ProgramadorSeguimientos;
use App\Services\Seguimientos\VentanaEnvio;
use App\Services\Seguimientos\VerificadorVigencia;
use App\Services\Whatsapp\EnviadorDocumentos;
use App\Services\Whatsapp\NormalizadorTelefono;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Spec 118 — US1: "Programar seguimiento" desde el menú de fila o el detalle del presupuesto. */
class SeguimientoPresupuestoController extends Controller
{
    public function __construct(
        private readonly ProgramadorSeguimientos $programador,
        private readonly PresentadorSeguimiento $presentador,
    ) {}

    public function contexto(Request $request, Presupuesto $presupuesto, EnviadorDocumentos $enviador, GeneradorPdf $generador): JsonResponse
    {
        $this->autorizar($request);

        $base = $enviador->contexto(new SeguimientoPresupuestoEnviable($presupuesto, $generador));
        $motivoNo = VerificadorVigencia::motivoPresupuesto($presupuesto);
        if (! $motivoNo && $presupuesto->cliente?->no_enviar_seguimientos) {
            $noPuede = 'El cliente está marcado "No enviar seguimientos".';
        }

        $programado = $this->programador->programadoPara(Seguimiento::clavePresupuesto($presupuesto->id));

        return response()->json($base + [
            'puede_programar' => ! $motivoNo && empty($noPuede),
            'motivo_no_puede' => $motivoNo?->etiqueta() ?? ($noPuede ?? null),
            'programado' => $programado ? $this->presentador->json($programado) : null,
            'seguimientos' => Seguimiento::query()->where('presupuesto_id', $presupuesto->id)->latest('id')->limit(20)
                ->with(['mensaje', 'respuesta', 'creadoPor:id,name', 'cliente'])->get()
                ->map(fn (Seguimiento $s) => $this->presentador->json($s))->all(),
        ]);
    }

    public function programar(Request $request, Presupuesto $presupuesto): JsonResponse
    {
        $this->autorizar($request);

        $datos = $request->validate([
            'cuando' => ['required', 'in:48h,72h,7d,fecha'],
            'fecha_hora' => ['nullable', 'required_if:cuando,fecha', 'date_format:Y-m-d\TH:i'],
            'telefono' => ['required', 'string', 'max:30'],
            'nombre_saludo' => ['nullable', 'string', 'max:60'],
        ], [], ['fecha_hora' => 'fecha y hora', 'telefono' => 'teléfono', 'nombre_saludo' => 'nombre para el saludo']);

        if ($motivo = VerificadorVigencia::motivoPresupuesto($presupuesto)) {
            return response()->json(['ok' => false, 'mensaje' => 'No se puede programar: '.$motivo->etiqueta().'.'], 422);
        }
        if ($presupuesto->cliente?->no_enviar_seguimientos) {
            return response()->json(['ok' => false, 'mensaje' => 'El cliente está marcado "No enviar seguimientos".'], 422);
        }

        $telefono = app(NormalizadorTelefono::class)->paraEnvio($datos['telefono']);
        if (! $telefono) {
            return response()->json(['ok' => false, 'mensaje' => NormalizadorTelefono::AYUDA_ENVIO, 'errors' => ['telefono' => [NormalizadorTelefono::AYUDA_ENVIO]]], 422);
        }

        $cuando = match ($datos['cuando']) {
            '48h' => now()->addHours(48),
            '72h' => now()->addHours(72),
            '7d' => now()->addDays(7),
            'fecha' => Carbon::createFromFormat('Y-m-d\TH:i', $datos['fecha_hora'], VentanaEnvio::ZONA)->utc(),
        };
        if ($cuando->lessThanOrEqualTo(now())) {
            return response()->json(['ok' => false, 'mensaje' => 'La fecha y hora tienen que ser futuras.', 'errors' => ['fecha_hora' => ['La fecha y hora tienen que ser futuras.']]], 422);
        }

        $nombre = trim((string) ($datos['nombre_saludo'] ?? ''));
        $seguimiento = $this->programador->programar(TipoSeguimiento::Presupuesto, OrigenSeguimiento::Boton, $cuando, [
            'cliente_id' => $presupuesto->cliente_id,
            'presupuesto_id' => $presupuesto->id,
            'telefono' => $telefono,
            'nombre_saludo' => $nombre !== '' ? mb_substr($nombre, 0, 60) : null,
            'creado_por_id' => $request->user()->id,
        ]);

        if (! $seguimiento) {
            $existente = $this->programador->programadoPara(Seguimiento::clavePresupuesto($presupuesto->id));

            return response()->json([
                'ok' => false,
                'mensaje' => 'Este presupuesto ya tiene un seguimiento programado. Podés cambiarle la fecha o cancelarlo.',
                'programado' => $existente ? $this->presentador->json($existente) : null,
            ], 409);
        }

        $json = $this->presentador->json($seguimiento->load('creadoPor:id,name', 'cliente'));

        return response()->json([
            'ok' => true,
            'mensaje' => 'Seguimiento programado para el '.$json['programado_para'].($json['sale_el'] ? ' (sale el '.$json['sale_el'].', fuera de la ventana horaria)' : '').'.',
            'seguimiento' => $json,
        ]);
    }

    private function autorizar(Request $request): void
    {
        abort_unless($request->user()->tienePermiso('presupuestos.ver'), 403, 'No tenés permiso para ver este presupuesto.');
    }
}
