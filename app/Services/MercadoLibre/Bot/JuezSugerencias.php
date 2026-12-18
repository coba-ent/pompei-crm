<?php

namespace App\Services\MercadoLibre\Bot;

/**
 * Juzga, para el informe, si lo que decidió el bot frente a un mensaje estuvo bien (pedido del
 * 17/12/2026). Mide la decisión, no el canal: la referencia es lo que contestó la persona del negocio,
 * desde el CRM o desde Mercado Libre. Sólo lee; no guarda el veredicto ni registra textos.
 */
class JuezSugerencias
{
    private float $costo = 0.0;

    public function __construct(private ConsultaIa $ia) {}

    public static function disponible(): bool
    {
        return filled(config('bot_mensajeria.ia.api_key'));
    }

    public function costo(): float
    {
        return $this->costo;
    }

    /**
     * ¿La respuesta del bot habría sido una buena primera respuesta?
     *
     * @return array{buena: ?bool, motivo: string}
     */
    public function respuesta(string $cliente, string $sugerido, ?string $enviado): array
    {
        $sistema = <<<'TXT'
        Revisás un bot que propone la primera respuesta a los mensajes de los clientes de un comercio de
        sanitarios que vende por Mercado Libre. Decidí si la respuesta propuesta por el bot era una buena
        primera respuesta al mensaje del cliente.

        Tenés como referencia lo que terminó contestando una persona del negocio. Cuenta como BUENA si en
        lo esencial dice lo mismo o va en la misma dirección (pide los mismos datos, da la misma
        información, hace la misma acción, como adjuntar la factura), aunque cambien las palabras, el
        saludo, el tono o el largo. También es buena si la persona agregó datos que el bot no podía saber
        (una dirección, un link, un horario) pero la respuesta del bot no contradice nada.
        Es MALA si dice algo distinto o falso, promete algo que no corresponde, no contesta lo que el
        cliente pidió, o la persona tuvo que decir algo esencial que el bot debía decir y no dijo.
        Si no hay respuesta de referencia, juzgá sólo si la propuesta contesta bien el mensaje.

        Devolvé sólo JSON: {"buena": true o false, "motivo": "frase corta en español"}
        TXT;

        $usuario = "MENSAJE DEL CLIENTE:\n{$cliente}\n\nRESPUESTA PROPUESTA POR EL BOT:\n{$sugerido}\n\n"
            ."LO QUE CONTESTÓ LA PERSONA:\n".($enviado ?: '(todavía nadie contestó)');

        return $this->preguntar($sistema, $usuario, 'buena');
    }

    /**
     * El bot no contestó y se lo pasó a una persona: ¿hacía falta una persona?
     *
     * @param  array<string, array{nombre: string, descripcion: string}>  $simples  casos que el bot contesta solo o sugiere
     * @return array{buena: ?bool, motivo: string}
     */
    public function derivacion(string $cliente, string $motivo, ?string $enviado, array $simples): array
    {
        $lista = implode("\n", array_map(fn ($c) => "- {$c['nombre']}: {$c['descripcion']}", $simples));

        $sistema = <<<TXT
        Revisás un bot que atiende los mensajes de los clientes de un comercio de sanitarios que vende por
        Mercado Libre. Frente a este mensaje el bot NO contestó: se lo pasó a una persona del negocio.
        Decidí si estuvo bien pasárselo a una persona.

        El bot sólo sabe contestar estos casos simples, con un texto fijo:
        {$lista}

        Estuvo BIEN si el mensaje no es ninguno de esos casos simples, si es uno de ellos pero el motivo que
        dio el bot muestra un dato que obligaba a que lo vea una persona (por ejemplo, el envío figura
        entregado pero el cliente dice que no le llegó), o si es una queja o un problema que necesita
        criterio humano. Estuvo MAL si era claramente uno de esos casos simples y nada impedía contestarlo
        con su texto fijo. Lo que contestó la persona sirve de referencia: si contestó algo que el bot no
        podía saber o decidir, pasárselo estuvo bien.

        Devolvé sólo JSON: {"bien": true o false, "motivo": "frase corta en español"}
        TXT;

        $usuario = "MENSAJE DEL CLIENTE:\n{$cliente}\n\nMOTIVO QUE DIO EL BOT:\n{$motivo}\n\n"
            ."LO QUE CONTESTÓ LA PERSONA:\n".($enviado ?: '(todavía nadie contestó)');

        return $this->preguntar($sistema, $usuario, 'bien');
    }

    /** @return array{buena: ?bool, motivo: string} */
    private function preguntar(string $sistema, string $usuario, string $clave): array
    {
        $r = $this->ia->json((string) config('bot_mensajeria.ia.modelo'), $sistema, $usuario);
        $this->costo += $r['costo'];

        $valor = $r['datos'][$clave] ?? null;
        if (! is_bool($valor)) {
            return ['buena' => null, 'motivo' => $r['error'] ?? 'La IA no dio un veredicto.'];
        }

        return ['buena' => $valor, 'motivo' => trim((string) ($r['datos']['motivo'] ?? ''))];
    }
}
