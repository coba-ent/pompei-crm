<?php

namespace App\Http\Requests\Mensajeria;

use App\Models\Integraciones\MercadoLibreGestion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/** Cambio de estado de una gestión de la bandeja (spec 126, FR-019). */
class ActualizarGestionRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false, 'message' => 'El estado de la gestión no es válido.', 'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return $this->user()->tienePermiso('mensajeria.responder');
    }

    public function rules(): array
    {
        return ['estado' => ['required', Rule::in([MercadoLibreGestion::RESUELTA, MercadoLibreGestion::ABIERTA])]];
    }
}
