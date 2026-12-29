<?php

namespace App\Http\Requests\Mensajeria;

use App\Services\MercadoLibre\Reclamos\AccionesReclamo;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Spec 136 (contracts/reclamo-acciones.md) — lo que mueve plata en un reclamo, siempre con el OK de una persona. */
class EjecutarAccionReclamoRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => $validator->errors()->first() ?: 'Revisá los datos.',
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return $this->user()->tienePermiso('mensajeria.reclamos.resolver');
    }

    public function rules(): array
    {
        return match ((string) $this->route('accion')) {
            'reembolso_parcial' => ['porcentaje' => ['required', 'numeric', 'gt:0', 'lt:100']],
            'devolver_dinero' => ['confirmo' => ['accepted']],
            'revision_falla' => [
                'motivo' => ['required', 'string', 'in:'.implode(',', array_keys(AccionesReclamo::MOTIVOS_REVISION))],
                'mensaje' => ['required', 'string', 'min:1', 'max:2000'],
                'fotos' => ['nullable', 'array', 'max:5'],
                'fotos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:5120'],
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'porcentaje.required' => 'Elegí el porcentaje del reembolso.',
            'porcentaje.lt' => 'El reembolso parcial no puede ser del 100 %: para eso está "Devolver el dinero".',
            'confirmo.accepted' => 'Confirmá que querés devolverle el dinero al comprador.',
            'motivo.required' => 'Elegí qué problema tuvo la devolución.',
            'motivo.in' => 'Elegí uno de los motivos de la lista.',
            'mensaje.required' => 'Contale a Mercado Libre qué pasó con la devolución.',
            'mensaje.max' => 'El mensaje no puede pasar los 2000 caracteres.',
            'fotos.max' => 'Se pueden adjuntar hasta 5 fotos.',
            'fotos.*.mimes' => 'Sólo fotos JPG o PNG.',
            'fotos.*.max' => 'Cada foto puede pesar hasta 5 MB.',
        ];
    }
}
