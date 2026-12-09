<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\Whatsapp\EstadoConexionWhatsapp;
use App\Enums\Whatsapp\UsoPlantilla;
use App\Models\Integraciones\WhatsappConfiguracion;
use App\Models\Integraciones\WhatsappPlantilla;
use App\Models\Integraciones\WhatsappUsoPlantilla;
use App\Models\Rol;

/**
 * Spec 117 — escenario base de los tests de WhatsApp: función activa, integración conectada y,
 * opcionalmente, los usos listos con una plantilla aprobada con PDF. Nunca habla con Meta real:
 * cada test arma su `Http::fake()`.
 */
trait ConWhatsapp
{
    protected const TOKEN = 'EAAGtokendeprueba1234567890abcdefXYZ9';

    protected const SECRET = 'secreto-de-la-app-abcd';

    protected function hacerAdmin(): void
    {
        auth()->user()->roles()->syncWithoutDetaching(Rol::firstOrCreate(['nombre' => 'Admin'], ['es_sistema' => true])->id);
    }

    /** Spec 119: "WhatsApp inactivo" ahora es "sin credenciales cargadas". */
    protected function quitarCredenciales(): void
    {
        WhatsappConfiguracion::instancia()->forceFill(['phone_number_id' => null, 'access_token' => null])->save();
        request()->attributes->remove('whatsapp_configurada');
    }

    protected function configurar(EstadoConexionWhatsapp $estado = EstadoConexionWhatsapp::Conectada): WhatsappConfiguracion
    {
        $c = WhatsappConfiguracion::instancia();
        $c->forceFill([
            'phone_number_id' => '1112223334',
            'waba_id' => '5556667778',
            'app_id' => '9990001112',
            'app_secret' => self::SECRET,
            'access_token' => self::TOKEN,
            'version_api' => 'v23.0',
            'estado' => $estado,
        ])->save();

        return $c;
    }

    protected function plantilla(array $atributos = []): WhatsappPlantilla
    {
        static $n = 0;
        $n++;

        return WhatsappPlantilla::create($atributos + [
            'meta_id' => 'tpl'.$n,
            'nombre' => 'crm_envio_'.$n,
            'idioma' => 'es_AR',
            'categoria' => 'UTILITY',
            'estado' => 'APPROVED',
            'formato_parametros' => 'positional',
            'tipo_encabezado' => 'DOCUMENT',
            'cuerpo' => 'Hola {{1}}, te enviamos el documento N° {{2}} del {{3}} por {{4}}.',
            'variables' => ['1', '2', '3', '4'],
            'sincronizada_en' => now(),
        ]);
    }

    protected function usoListo(UsoPlantilla $uso, ?WhatsappPlantilla $plantilla = null): WhatsappUsoPlantilla
    {
        $plantilla ??= $this->plantilla();

        return WhatsappUsoPlantilla::create([
            'uso' => $uso->value,
            'plantilla_id' => $plantilla->id,
            'mapa_variables' => $uso->mapaSugerido(),
        ]);
    }

    protected function firmar(string $cuerpo, string $secreto = self::SECRET): string
    {
        return 'sha256='.hash_hmac('sha256', $cuerpo, $secreto);
    }

    protected function webhook(array $payload, ?string $firma = null)
    {
        $cuerpo = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $firma ?? $this->firmar($cuerpo),
        ], $cuerpo);
    }
}
