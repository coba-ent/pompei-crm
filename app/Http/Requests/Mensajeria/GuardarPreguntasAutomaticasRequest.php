<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Interruptor de preguntas automáticas del bot (spec 133, FR-008): sólo administradores. */
class GuardarPreguntasAutomaticasRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return $this->user()->esAdmin();
    }

    public function rules(): array
    {
        return ['activa' => ['required', 'boolean']];
    }

    public function messages(): array
    {
        return ['activa.required' => 'Falta indicar si se prende o se apaga.', 'activa.boolean' => 'El valor del interruptor no es válido.'];
    }
}
