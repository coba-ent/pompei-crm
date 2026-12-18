<?php

namespace App\Http\Requests\Mensajeria;

use App\Services\MercadoLibre\Bot\CatalogoCasos;
use App\Services\MercadoLibre\Bot\FueraHorario\HorarioAtencion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Respuesta automática fuera de horario (spec 131, FR-009): interruptor, horario, espera y texto. */
class GuardarFueraHorarioBotRequest extends FormRequest
{
    private const HORA = '/^([01]\d|2[0-3]):[0-5]\d$/';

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
            'activa' => ['required', 'boolean'],
            'espera_minutos' => ['required', 'integer', 'min:1', 'max:120'],
            'horario' => ['nullable', 'array'],
            'horario.*' => ['array'],
            'horario.*.*.desde' => ['required', 'regex:'.self::HORA],
            'horario.*.*.hasta' => ['required', 'regex:'.self::HORA],
            'texto' => ['required', 'string', 'max:'.(int) config('bot_mensajeria.fuera_horario.max_caracteres', 2000)],
        ];
    }

    public function messages(): array
    {
        return [
            'horario.*.*.desde.required' => 'Falta la hora de inicio.',
            'horario.*.*.hasta.required' => 'Falta la hora de fin.',
            'horario.*.*.desde.regex' => 'Usá el formato HH:MM (24 h).',
            'horario.*.*.hasta.regex' => 'Usá el formato HH:MM (24 h).',
            'espera_minutos.min' => 'La espera va de 1 a 120 minutos.',
            'espera_minutos.max' => 'La espera va de 1 a 120 minutos.',
            'texto.required' => 'Escribí el texto de la respuesta.',
            'texto.max' => 'El texto supera los 2000 caracteres que acepta Mercado Libre.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->horario() as $dia => $franjas) {
                $ordenadas = $franjas;
                foreach ($franjas as $i => [$desde, $hasta]) {
                    if ($desde >= $hasta) {
                        $v->errors()->add("horario.{$dia}.{$i}.hasta", 'Tiene que terminar después de empezar.');
                    }
                }
                usort($ordenadas, fn ($a, $b) => strcmp($a[0], $b[0]));
                for ($i = 1; $i < count($ordenadas); $i++) {
                    if ($ordenadas[$i][0] < $ordenadas[$i - 1][1]) {
                        $v->errors()->add("horario.{$dia}.{$i}.desde", 'Las franjas del día se superponen.');
                    }
                }
            }

            $texto = (string) $this->input('texto');
            $armado = str_replace('{horario}', app(HorarioAtencion::class)->con($this->horario())->enPalabras(), $texto);
            if (CatalogoCasos::tieneContacto($texto) || CatalogoCasos::tieneContacto($armado)) {
                $v->errors()->add('texto', 'El texto no puede tener teléfonos, mails ni links: Mercado Libre los borra.');
            } elseif (mb_strlen($armado) > (int) config('bot_mensajeria.fuera_horario.max_caracteres', 2000)) {
                $v->errors()->add('texto', 'Con el horario completo, el texto supera los 2000 caracteres que acepta Mercado Libre.');
            }
        }];
    }

    /** @return array<int, list<array{0: string, 1: string}>> */
    public function horario(): array
    {
        $entrada = (array) $this->input('horario', []);
        $horario = [];
        foreach (range(1, 7) as $dia) {
            $horario[$dia] = array_values(array_map(
                fn ($f) => [(string) ($f['desde'] ?? ''), (string) ($f['hasta'] ?? '')],
                (array) ($entrada[$dia] ?? $entrada[(string) $dia] ?? [])
            ));
        }

        return $horario;
    }
}
