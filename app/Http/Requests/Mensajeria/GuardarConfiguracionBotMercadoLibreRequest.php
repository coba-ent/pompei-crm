<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Encender o apagar el bot (spec 126, FR-026/FR-027). */
class GuardarConfiguracionBotMercadoLibreRequest extends FormRequest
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
        return [
            'activo' => ['required', 'boolean', function ($atributo, $valor, $fallar) {
                if ($this->boolean('activo') && trim((string) config('bot_mensajeria.ia.api_key')) === '') {
                    $fallar('No se puede encender el bot: falta cargar la clave de la IA en el servidor.');
                }
            }],
        ];
    }
}
