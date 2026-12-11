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
        // Spec 120: mismas reglas que el alta (ReglasPlanificacion), más estado y ventas.
        // Spec 123: con la planificación actual, para no revalidar la agenda si no se movió.
        return ReglasPlanificacion::alta('', $this->route('planificacion')) + [
            // Cancelar = eliminar (10/12/2026): no se guarda una planificación "cancelada".
            'estado' => 'nullable|in:pendiente,realizada',
            'venta_ids' => 'nullable|array',
            'venta_ids.*' => 'integer|exists:ventas,id',
        ];
    }

    public function messages(): array
    {
        return ReglasPlanificacion::mensajes();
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
