<?php

namespace App\Services\MercadoLibre\Bot\Preguntas;

use App\Models\Integraciones\MercadoLibreConversacion;
use App\Models\Integraciones\MercadoLibreMensaje;
use App\Services\MercadoLibre\Bot\MensajeTanda;
use App\Services\MercadoLibre\Bot\MotorDecision;
use Carbon\CarbonInterface;

/** Busca la respuesta de una pregunta de publicación (spec 128). No guarda ni envía: eso es de quien lo llama. */
class SugeridorPreguntas
{
    public function __construct(
        private readonly LectorPublicacion $lector,
        private readonly FuentesDeLaPregunta $fuentes,
        private readonly RedactorRespuestas $redactor,
        private readonly ComprobadorRespuesta $comprobador,
    ) {}

    /** @return array{resultado: ResultadoPregunta, mensaje_ids: list<int>} */
    public function decidir(MercadoLibreConversacion $conversacion): array
    {
        $mensajes = $conversacion->mensajes()->reorder('enviado_en')->orderBy('id')->get();
        $corte = $mensajes->reverse()->search(fn (MercadoLibreMensaje $m) => $m->origen === 'negocio');
        $previos = $corte === false ? $mensajes->take(0) : $mensajes->take($corte + 1);
        $sinContestar = $mensajes->skip($previos->count())->values();
        $itemId = (string) $conversacion->publicacion_id_ml;
        $leido = $itemId !== '' ? $this->lector->leer($itemId) : null;

        return [
            'mensaje_ids' => $sinContestar->pluck('id')->all(),
            'resultado' => $leido === null
                ? new ResultadoPregunta(ResultadoPregunta::NADA, 'sin publicación', error: 'No se pudo leer la publicación en Mercado Libre.')
                : $this->buscar($itemId, $leido, $sinContestar->map(fn ($m) => (string) $m->texto)->all(),
                    $previos->map(fn ($m) => new MensajeTanda($m->origen, (string) $m->texto))->values()->all()),
        ];
    }

    /**
     * @param  list<string>  $preguntas
     * @param  list<MensajeTanda>  $charla
     */
    public function buscar(string $itemId, array $leido, array $preguntas, array $charla = [], ?CarbonInterface $antesDe = null, ?string $modelo = null): ResultadoPregunta
    {
        MotorDecision::verificarConfiguracion();

        $delComprador = [...array_map(fn (MensajeTanda $m) => $m->texto, array_filter($charla, fn (MensajeTanda $m) => $m->esDelComprador())), ...$preguntas];
        // La pregunta anterior ayuda a encontrar el producto ("¿y cuánto sale?").
        $fuentes = $this->fuentes->armar($itemId, $leido, implode(' ', array_slice($delComprador, -3)), $antesDe);
        $r = $this->redactor->redactar($fuentes, $charla, $preguntas, $modelo);

        if ($r['propuesta'] === null) {
            return new ResultadoPregunta(ResultadoPregunta::NADA, 'error de la IA', costoUsd: $r['costo'], modelo: $r['modelo'],
                error: 'No se pudo buscar la respuesta: la IA no respondió bien.');
        }

        return $this->comprobador->revisar($r['propuesta'], $fuentes, $delComprador, ['costoUsd' => $r['costo'], 'modelo' => $r['modelo']]);
    }
}
