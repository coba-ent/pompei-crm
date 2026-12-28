<?php

namespace App\Http\Requests\Mensajeria;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Spec 134, FR-016/FR-017 — respuesta a un reclamo: texto y hasta 5 archivos (jpg, png, pdf; 5 MB cada uno). */
class ResponderReclamoRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => $validator->errors()->first() ?: 'No se pudo enviar la respuesta, revisá el texto y los archivos.',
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
            'texto' => ['required', 'string', 'max:2000'],
            'archivos' => ['nullable', 'array', 'max:5'],
            'archivos.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'adjuntar_factura' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'texto.required' => 'Escribí la respuesta.',
            'texto.max' => 'La respuesta no puede pasar los 2000 caracteres.',
            'archivos.max' => 'Se pueden adjuntar hasta 5 archivos.',
            'archivos.*.mimes' => 'Sólo se pueden adjuntar fotos JPG o PNG y archivos PDF.',
            'archivos.*.max' => 'Cada archivo puede pesar hasta 5 MB.',
        ];
    }
}
