<?php

namespace App\Http\Requests\Planificacion;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Edición de Planificación (spec 107): mismas reglas que el alta. */
class UpdatePlanificacionRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'No se guardó la planificación, revise el formulario.',
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tipo' => 'required|in:instalacion,envio,otro',
            'fecha' => 'required|date',
            'hora' => 'nullable|date_format:H:i',
            'estado' => 'nullable|in:pendiente,realizada,cancelada',
            'direccion' => 'nullable|string|max:255',
            'notas' => 'nullable|string',
            'tecnico_id' => 'nullable|exists:tecnicos,id|prohibited_if:tipo,envio',
            'transportista_id' => 'nullable|exists:transportistas,id|prohibited_if:tipo,instalacion',
            'transportista_nombre' => 'nullable|string|max:255',
            'responsable_id' => 'nullable|exists:users,id',
            'venta_ids' => 'nullable|array',
            'venta_ids.*' => 'integer|exists:ventas,id',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->filled('transportista_id') && $this->filled('transportista_nombre')) {
                $validator->errors()->add('transportista_nombre', 'No se puede indicar un transportista existente y uno nuevo a la vez.');
            }
        });
    }
}
