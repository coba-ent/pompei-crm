<?php

namespace Tests\Unit\Whatsapp;

use App\Services\Whatsapp\NormalizadorTelefono;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Spec 117 (research R9) — normalización de teléfonos cargados a mano. */
class NormalizadorTelefonoTest extends TestCase
{
    public static function casos(): array
    {
        return [
            'AMBA con 0 y 15' => ['011 15 5555-6666', '+5491155556666', true],
            'Córdoba con paréntesis, 0 y 15' => ['(0351) 15-555-6666', '+5493515556666', true],
            'AMBA sin 0 ni 15' => ['11 5555 6666', '+5491155556666', true],
            'con 0 sin 15' => ['0351 555-6666', '+5493515556666', true],
            'internacional con 9' => ['+54 9 11 5555 6666', '+5491155556666', true],
            'internacional sin 9' => ['+54 11 5555 6666', '+5491155556666', true],
            'internacional con 0 y 15' => ['+54 011 15 5555 6666', '+5491155556666', true],
            'sin + pero con 549' => ['5491155556666', '+5491155556666', true],
            'prefijo 00' => ['0054 9 11 5555 6666', '+5491155556666', true],
            'extranjero' => ['+34 600 123 456', '+34600123456', true],
            '15 sin área: se propone AMBA y se pide revisar' => ['15 5555-6666', '+5491155556666', false],
            'sin área' => ['5555-6666', null, false],
            'vacío' => ['', null, false],
            'basura' => ['sin teléfono', null, false],
            'internacional demasiado corto' => ['+1 234', null, false],
        ];
    }

    #[DataProvider('casos')]
    public function test_normaliza(string $entrada, ?string $esperado, bool $seguro): void
    {
        $r = (new NormalizadorTelefono)->normalizar($entrada);

        $this->assertSame($esperado, $r['e164']);
        $this->assertSame($seguro, $r['seguro']);
    }

    public function test_valido(): void
    {
        $this->assertTrue(NormalizadorTelefono::valido('+5491155556666'));
        $this->assertFalse(NormalizadorTelefono::valido('5491155556666'));
        $this->assertFalse(NormalizadorTelefono::valido('+0491155556666'));
        $this->assertFalse(NormalizadorTelefono::valido(null));
    }

    public function test_ultimos_diez_iguala_con_y_sin_9(): void
    {
        $this->assertSame('1155556666', NormalizadorTelefono::ultimosDiez('5491155556666'));
        $this->assertSame('1155556666', NormalizadorTelefono::ultimosDiez('+54 11 5555-6666'));
        $this->assertNull(NormalizadorTelefono::ultimosDiez('5555'));
    }
}
