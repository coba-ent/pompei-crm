<?php

namespace Tests\Feature\Mensajeria;

use App\Enums\MercadoLibre\EstadoConexion;
use App\Models\Integraciones\MercadoLibreConfiguracion;
use App\Models\Integraciones\MercadoLibreCuenta;
use App\Models\Integraciones\MercadoLibreOrden;
use App\Models\Permiso;
use App\Models\Rol;

/** Preparación común de los tests de la bandeja de Mercado Libre (spec 124). */
trait PreparaMensajeria
{
    protected function prepararMensajeria(bool $admin = true): void
    {
        Permiso::updateOrCreate(['codigo' => 'mensajeria.ver'], ['descripcion' => 'Ver', 'modulo' => 'mensajeria']);
        Permiso::updateOrCreate(['codigo' => 'mensajeria.responder'], ['descripcion' => 'Responder', 'modulo' => 'mensajeria']);

        if ($admin && auth()->user()) {
            $rol = Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true]);
            auth()->user()->roles()->attach($rol->id);
        }

        MercadoLibreConfiguracion::actual()->update([
            'client_id' => '123456789012', 'client_secret' => 'clave-secreta-de-prueba-32chars', 'site_id' => 'MLA',
        ]);

        MercadoLibreCuenta::create([
            'ml_user_id' => 1, 'nickname' => 'CUENTA', 'site_id' => 'MLA',
            'estado' => EstadoConexion::Conectada->value, 'access_token' => 'atk', 'refresh_token' => 'rtk',
            'token_expira_en' => now()->addHours(3), 'vinculada_en' => now(),
        ]);
    }

    protected function crearOrden(array $atributos = []): MercadoLibreOrden
    {
        return MercadoLibreOrden::create($atributos + [
            'ml_order_id' => '555000111', 'estado_ml' => 'paid', 'estado_orden' => 'pagada',
            'estado_conversion' => 'lista', 'fecha_creada' => now(), 'total' => 100,
            'moneda' => 'ARS', 'comprador_ml_id' => '987', 'sincronizada_en' => now(),
        ]);
    }

    protected function notificar(string $topic, string $resource)
    {
        return $this->postJson('/webhooks/mercadolibre', [
            'resource' => $resource, 'user_id' => 1, 'topic' => $topic,
            'application_id' => 123456789012, 'attempts' => 1,
        ]);
    }
}
