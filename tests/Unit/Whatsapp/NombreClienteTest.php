<?php

namespace Tests\Unit\Whatsapp;

use App\Models\Cliente;
use App\Services\Whatsapp\NombreCliente;
use PHPUnit\Framework\TestCase;

/** Spec 117 — ~11.300 clientes tienen el teléfono escrito dentro del nombre. */
class NombreClienteTest extends TestCase
{
    private function cliente(string $nombre, ?string $pila = null): Cliente
    {
        return new Cliente(['nombre' => $nombre, 'nombre_pila' => $pila]);
    }

    public function test_saludo_sin_el_telefono_y_sin_gritar(): void
    {
        $this->assertSame('Tania', NombreCliente::paraSaludo($this->cliente('TANIA 1157822317')));
        $this->assertSame('solange', NombreCliente::paraSaludo($this->cliente('solange 11 28504328')));
        $this->assertSame('Diego Martin', NombreCliente::paraSaludo($this->cliente('DIEGO MARTIN 1565490489')));
        $this->assertSame('Mercedes', NombreCliente::paraSaludo($this->cliente('Arq. Mercedes Guaglianone 1153832536', 'Mercedes ')));
        $this->assertSame('Ferretería Zapata', NombreCliente::paraSaludo($this->cliente('Ferretería Zapata')));
        $this->assertNull(NombreCliente::paraSaludo($this->cliente('1157822317')));
        $this->assertNull(NombreCliente::paraSaludo(null));
    }

    /** "Hola consumidor final" queda mal: los clientes comodín usan el saludo genérico. */
    public function test_clientes_comodin_no_se_usan_para_saludar(): void
    {
        foreach (['CONSUMIDOR FINAL', 'consumidor final', 'Consumidor Final.', 'NO USAR MAS', 'NO USAR MAS 2', 'ENVIOS', 'Envíos'] as $nombre) {
            $this->assertNull(NombreCliente::paraSaludo($this->cliente($nombre)), $nombre);
        }
        // Si el comodín tiene nombre de pila cargado, se usa ése.
        $this->assertSame('Marta', NombreCliente::paraSaludo($this->cliente('CONSUMIDOR FINAL', 'Marta')));
        $this->assertSame('Plomero', NombreCliente::paraSaludo($this->cliente('Plomero')));
    }

    public function test_telefono_en_el_nombre(): void
    {
        $this->assertSame('1157822317', NombreCliente::telefonoEnNombre($this->cliente('TANIA 1157822317')));
        $this->assertSame('11 28504328', NombreCliente::telefonoEnNombre($this->cliente('solange 11 28504328')));
        $this->assertNull(NombreCliente::telefonoEnNombre($this->cliente('Ferretería Zapata')));
        $this->assertNull(NombreCliente::telefonoEnNombre($this->cliente('Local 123')));
    }
}
