<?php

namespace App\Http\Requests\Tecnico;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Edición de Técnico (spec 107): mismo body que el alta. */
class UpdateTecnicoRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'No se guardó el técnico, revise el formulario.',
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
            'nombre' => 'required|string|max:150',
            'telefono' => 'nullable|string|max:50',
            'especialidad' => 'nullable|string|max:100',
            'activo' => 'nullable|boolean',
        ];
    }
}
