<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Envío de una respuesta manual a una conversación de Mensajería (spec 032, US2). */
class EnviarRespuestaMercadoLibreRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => 'No se pudo enviar la respuesta, revisá el texto.',
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return $this->user()->tienePermiso('mensajeria.responder');
    }

    public function rules(): array
    {
        return [
            // Mercado Libre acepta 350 caracteres en post-venta y 2000 en preguntas (spec 126).
            'texto' => ['required', 'string', 'max:'.($this->route('conversacion')?->tipo === 'post_venta'
                ? (int) config('bot_mensajeria.max_caracteres', 350) : 2000)],
            'sugerencia_id' => ['nullable', 'integer', 'exists:ml_sugerencias,id'],
            // Spec 127: no se aceptan ids de comprobantes, el servidor usa los de la sugerencia o los de la compra.
            'adjuntar_factura' => ['nullable', 'boolean'],
        ];
    }
}
