<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Interruptores de post-venta automática del bot, el general y el de cada caso (spec 135, FR-001): sólo administradores. */
class GuardarPostventaAutomaticaRequest extends FormRequest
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
