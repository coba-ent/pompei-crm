<?php

namespace App\Http\Requests\Venta;

use App\Services\Arca\EnvioMasivoVentas;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Una tanda del envío masivo a ARCA (spec 109, contracts §2).
 *
 * A diferencia de la previsualización, este request **sí emite comprobantes**: sólo acepta ids
 * explícitos (nunca "todos"), y como máximo una tanda por llamada.
 */
class EnvioMasivoArcaTandaRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        // El permiso `ventas.ver` lo aplica el grupo de rutas (routes/web.php) — FR-010.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.EnvioMasivoVentas::TAMANO_TANDA],
            'ids.*' => ['integer', 'exists:ventas,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.max' => 'Una tanda no puede tener más de '.EnvioMasivoVentas::TAMANO_TANDA.' Ventas.',
        ];
    }
}
