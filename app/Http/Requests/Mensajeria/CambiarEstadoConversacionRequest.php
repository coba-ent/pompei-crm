<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/** Resolver una conversación sin contestarla, o volverla a pendiente (spec 130). */
class CambiarEstadoConversacionRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false, 'message' => 'El estado de la conversación no es válido.', 'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return $this->user()->tienePermiso('mensajeria.responder');
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in(['resuelta', 'pendiente'])],
            'ultimo_mensaje_id' => ['required_if:estado,resuelta', 'integer'],
            // Lo anotado (factura, cambio…) que la persona dio por hecho al resolver.
            'gestiones' => ['array'],
            'gestiones.*' => ['integer'],
        ];
    }
}
