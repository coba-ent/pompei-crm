<?php

namespace App\Http\Requests\Venta;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Previsualización del envío masivo a ARCA (spec 109, contracts §1).
 *
 * Recibe siempre una lista explícita de ids: la selección del listado (que se conserva entre
 * páginas) o el resultado de "Seleccionar las N ventas", ya resuelto a ids por
 * `VentaController::idsDelFiltro()`.
 */
class EnvioMasivoArcaRequest extends FormRequest
{
    /** Tope de un lote: evita disparar por error el envío de todo el histórico sin filtrar. */
    public const MAXIMO = 1000;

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
     * Sin `exists` por id a propósito: con una selección de cientos de Ventas serían cientos de
     * consultas. Un id que no existe no rompe nada — `EnvioMasivoVentas::clasificar()` lo informa
     * como omitido.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO],
            'ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Seleccioná al menos una Venta.',
            'ids.min' => 'Seleccioná al menos una Venta.',
            'ids.max' => 'Se pueden enviar hasta '.self::MAXIMO.' Ventas por vez. Achicá la selección con los filtros.',
        ];
    }
}
