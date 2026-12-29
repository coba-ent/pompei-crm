<?php

namespace App\Http\Requests\Mensajeria;

use App\Services\MercadoLibre\Bot\CatalogoCasos;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Textos del primer contacto en los reclamos (spec 136, FR-020): sólo administradores, sin contactos ni links. */
class GuardarTextosReclamosRequest extends FormRequest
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
        $reglas = ['textos' => ['required', 'array']];
        foreach ((array) config('bot_mensajeria.reclamos.textos', []) as $grupo => $zonas) {
            foreach (array_keys((array) $zonas) as $zona) {
                $reglas["textos.{$grupo}.{$zona}"] = ['required', 'string', 'min:20', 'max:350', function ($atributo, $valor, $fallar) {
                    if (CatalogoCasos::tieneContacto((string) $valor)) {
                        $fallar('El texto no puede tener teléfonos, mails ni links: Mercado Libre lo modera.');
                    }
                }];
            }
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'textos.*.*.required' => 'Ningún texto puede quedar vacío.',
            'textos.*.*.min' => 'Cada texto tiene que tener al menos 20 caracteres.',
            'textos.*.*.max' => 'Cada texto puede tener hasta 350 caracteres.',
        ];
    }
}
