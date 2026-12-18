<?php

namespace App\Http\Requests\Mensajeria;

use App\Models\Integraciones\MercadoLibreBotConfiguracion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/** El modo del bot: Apagado, Sugerencias o Automático (spec 126 FR-026/FR-027; spec 132 FR-008/FR-009). */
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
            'modo' => ['required', 'string', Rule::in(MercadoLibreBotConfiguracion::MODOS), function ($atributo, $valor, $fallar) {
                if ($valor !== MercadoLibreBotConfiguracion::APAGADO && trim((string) config('bot_mensajeria.ia.api_key')) === '') {
                    $fallar('No se puede encender el bot: falta cargar la clave de la IA en el servidor.');
                }
            }],
        ];
    }
}
