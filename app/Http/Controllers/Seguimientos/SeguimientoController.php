<?php

namespace App\Http\Controllers\Seguimientos;

use App\Enums\Seguimientos\EstadoSeguimiento;
use App\Enums\Seguimientos\MotivoSeguimiento;
use App\Enums\Seguimientos\OrigenSeguimiento;
use App\Enums\Seguimientos\TipoSeguimiento;
use App\Enums\Whatsapp\EstadoMensaje;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Models\Seguimientos\Seguimiento;
use App\Services\Seguimientos\EnviadorSeguimientos;
use App\Services\Seguimientos\PresentadorSeguimiento;
use App\Services\Seguimientos\ProgramadorSeguimientos;
use App\Services\Seguimientos\RespuestasSeguimiento;
use App\Services\Seguimientos\VentanaEnvio;
use App\Services\Seguimientos\VerificadorVigencia;
use App\Services\Whatsapp\NormalizadorTelefono;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/** Spec 118 — US4: pantalla Ingresos → Seguimientos y sus acciones. */
class SeguimientoController extends Controller
{
    public function __construct(
        private readonly ProgramadorSeguimientos $programador,
        private readonly PresentadorSeguimiento $presentador,
    ) {}

    public function index(Request $request)
    {

        return view('seguimientos.index', [
            'CurrentPage' => 'seguimientos',
            'esAdmin' => $request->user()->esAdmin(),
            'puedeGestionar' => $request->user()->tienePermiso('seguimientos.gestionar'),
            'avisosUsos' => $this->avisosUsos(),
            'tipos' => TipoSeguimiento::cases(),
            'origenes' => OrigenSeguimiento::cases(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->filtrar(Seguimiento::query()->with(['cliente', 'mensaje', 'respuesta', 'creadoPor:id,name', 'productoRecambio.producto']), $request);

        return DataTables::eloquent($query)
            ->addColumn('fila', fn (Seguimiento $s) => $this->presentador->json($s))
            ->orderColumn('programado_para', fn ($q, $orden) => $q->orderBy('programado_para', $orden === 'asc' ? 'asc' : 'desc'))
            ->filterColumn('cliente', fn ($q, $palabra) => $q->whereHas('cliente', fn ($c) => $c->where('nombre', 'like', '%'.$palabra.'%')))
            // Sólo lo que la tabla usa: sin esto viajaba la ficha entera del cliente en cada fila.
            ->only(['id', 'tipo', 'estado', 'origen', 'cliente_id', 'presupuesto_id', 'telefono', 'programado_para', 'motivo', 'creado_por_id', 'fila'])
            ->toJson();
    }

    public function kpis(Request $request): JsonResponse
    {
        $base = fn () => $this->filtrar(Seguimiento::query(), $request, false);

        return response()->json([
            'programado' => $base()->where('estado', EstadoSeguimiento::Programado->value)->count(),
            'enviado' => $base()->where('estado', EstadoSeguimiento::Enviado->value)->count(),
            'respondido' => $base()->whereNotNull('respondido_en')->count(),
            'cancelado' => $base()->where('estado', EstadoSeguimiento::Cancelado->value)->count(),
            'fallido' => $base()->where(fn ($q) => $q->where('estado', EstadoSeguimiento::Fallido->value)
                ->orWhereHas('mensaje', fn ($m) => $m->where('estado', EstadoMensaje::Fallido->value)))->count(),
            'omitido' => $base()->where('estado', EstadoSeguimiento::Omitido->value)->count(),
        ]);
    }

    public function cancelar(Request $request, Seguimiento $seguimiento): JsonResponse
    {
        if (! $this->programador->cancelar($seguimiento, MotivoSeguimiento::CanceladoUsuario, $request->user()->id)) {
            return response()->json(['ok' => false, 'mensaje' => 'Sólo se puede cancelar un seguimiento programado.'], 422);
        }

        return response()->json(['ok' => true, 'mensaje' => 'Seguimiento cancelado.', 'seguimiento' => $this->presentador->json($seguimiento->refresh())]);
    }

    public function reprogramar(Request $request, Seguimiento $seguimiento): JsonResponse
    {
        $cuando = $this->fechaFutura($request);

        if (! $this->programador->reprogramar($seguimiento, $cuando, $request->user()->id)) {
            return response()->json(['ok' => false, 'mensaje' => 'Sólo se puede cambiar la fecha de un seguimiento programado.'], 422);
        }

        $json = $this->presentador->json($seguimiento->refresh());

        return response()->json(['ok' => true, 'mensaje' => 'Nueva fecha: '.$json['programado_para'].'.', 'seguimiento' => $json]);
    }

    /** "Enviar ahora": ignora la ventana y el tope (lo decidió una persona), no la vigencia. */
    public function enviarAhora(Request $request, Seguimiento $seguimiento, EnviadorSeguimientos $enviador): JsonResponse
    {
        $r = $enviador->enviar($seguimiento, false, $request->user());

        $status = match ($r['resultado']) {
            'enviado' => 200,
            'ocupado' => 409,
            'no_programado', 'no_listo' => 422,
            default => 200,
        };

        return response()->json([
            'ok' => $r['resultado'] === 'enviado',
            'resultado' => $r['resultado'],
            'mensaje' => $r['mensaje'],
            'seguimiento' => $this->presentador->json($seguimiento->refresh()),
        ], $status);
    }

    public function reintentar(Request $request, Seguimiento $seguimiento): JsonResponse
    {
        $request->validate([
            'telefono' => ['nullable', 'string', 'max:30'],
            'fecha_hora' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [], ['telefono' => 'teléfono', 'fecha_hora' => 'fecha y hora']);

        $visible = $seguimiento->estadoVisible()['clave'];
        $reintentable = in_array($seguimiento->estado, [EstadoSeguimiento::Fallido, EstadoSeguimiento::Omitido], true)
            || ($seguimiento->estado === EstadoSeguimiento::Enviado && $visible === 'fallido');
        if (! $reintentable) {
            return response()->json(['ok' => false, 'mensaje' => 'Sólo se reintenta un seguimiento fallido u omitido.'], 422);
        }
        if ($seguimiento->cliente?->no_enviar_seguimientos) {
            return response()->json(['ok' => false, 'mensaje' => 'El cliente está marcado "No enviar seguimientos".'], 422);
        }
        if ($seguimiento->tipo === TipoSeguimiento::Presupuesto && ($motivo = VerificadorVigencia::motivoPresupuesto($seguimiento->presupuesto))) {
            return response()->json(['ok' => false, 'mensaje' => 'No se puede reintentar: '.$motivo->etiqueta().'.'], 422);
        }

        $telefono = null;
        if ($request->filled('telefono')) {
            $telefono = app(NormalizadorTelefono::class)->paraEnvio($request->input('telefono'));
            if (! $telefono) {
                return response()->json(['ok' => false, 'mensaje' => NormalizadorTelefono::AYUDA_ENVIO, 'errors' => ['telefono' => [NormalizadorTelefono::AYUDA_ENVIO]]], 422);
            }
        }

        $cuando = $request->filled('fecha_hora')
            ? Carbon::createFromFormat('Y-m-d\TH:i', $request->input('fecha_hora'), VentanaEnvio::ZONA)->utc()
            : now();

        $nuevo = $this->programador->reintentar($seguimiento, $cuando, $telefono, $request->user()->id);
        if (! $nuevo) {
            return response()->json(['ok' => false, 'mensaje' => 'Ya hay otro seguimiento programado para lo mismo.'], 409);
        }

        return response()->json(['ok' => true, 'mensaje' => 'Reintento programado para el '.PresentadorSeguimiento::fecha($nuevo->programado_para).'.', 'seguimiento' => $this->presentador->json($nuevo)]);
    }

    public function noEnviar(Request $request, Cliente $cliente, RespuestasSeguimiento $respuestas): JsonResponse
    {
        $request->validate(['valor' => ['required', 'boolean']]);

        if ($request->boolean('valor')) {
            $respuestas->marcarNoEnviar($cliente, 'Marcado a mano por '.$request->user()->name, $request->user()->id);

            return response()->json(['ok' => true, 'mensaje' => 'El cliente no va a recibir seguimientos. Se cancelaron los programados.']);
        }

        $respuestas->desmarcarNoEnviar($cliente);

        return response()->json(['ok' => true, 'mensaje' => 'El cliente vuelve a recibir seguimientos.']);
    }

    /** FR-042: usos sin plantilla aprobada, para el aviso de la pantalla. */
    public function avisosUsos(): array
    {
        $avisos = [];
        foreach ([UsoPlantilla::SeguimientoPresupuesto, UsoPlantilla::RecordatorioRecambio] as $uso) {
            $asignacion = WhatsappUsoPlantilla::para($uso);
            $motivo = $asignacion->exists ? $asignacion->motivoNoListo() : 'No hay una plantilla asignada a "'.$uso->etiqueta().'".';
            if ($motivo) {
                $avisos[] = $motivo;
            }
        }

        return $avisos;
    }

    private function filtrar(Builder $query, Request $request, bool $conEstado = true): Builder
    {
        if ($conEstado && $request->filled('estado')) {
            $estados = (array) $request->input('estado');
            $query->where(function (Builder $q) use ($estados) {
                foreach ($estados as $estado) {
                    match ($estado) {
                        'respondido' => $q->orWhereNotNull('respondido_en'),
                        'fallido' => $q->orWhere('estado', EstadoSeguimiento::Fallido->value)
                            ->orWhereHas('mensaje', fn ($m) => $m->where('estado', EstadoMensaje::Fallido->value)),
                        default => $q->orWhere('estado', $estado),
                    };
                }
            });
        }
        foreach (['tipo', 'origen'] as $campo) {
            if ($request->filled($campo)) {
                $query->whereIn($campo, (array) $request->input($campo));
            }
        }
        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', (int) $request->input('cliente_id'));
        }
        if ($request->filled('presupuesto_id')) {
            $query->where('presupuesto_id', (int) $request->input('presupuesto_id'));
        }
        if ($request->filled('desde')) {
            $query->where('programado_para', '>=', Carbon::parse($request->input('desde'), VentanaEnvio::ZONA)->startOfDay()->utc());
        }
        if ($request->filled('hasta')) {
            $query->where('programado_para', '<=', Carbon::parse($request->input('hasta'), VentanaEnvio::ZONA)->endOfDay()->utc());
        }

        return $query;
    }

    private function fechaFutura(Request $request): Carbon
    {
        $request->validate(['fecha_hora' => ['required', 'date_format:Y-m-d\TH:i']], [], ['fecha_hora' => 'fecha y hora']);
        $cuando = Carbon::createFromFormat('Y-m-d\TH:i', $request->input('fecha_hora'), VentanaEnvio::ZONA)->utc();
        if ($cuando->lessThanOrEqualTo(now())) {
            abort(response()->json(['ok' => false, 'message' => 'La fecha y hora tienen que ser futuras.', 'errors' => ['fecha_hora' => ['La fecha y hora tienen que ser futuras.']]], 422));
        }

        return $cuando;
    }
}
