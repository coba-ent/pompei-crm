<?php

namespace App\Providers;

use App\Models\Cobro;
use App\Models\Compra;
use App\Models\Gasto;
use App\Models\Integraciones\MercadoLibrePublicacionProducto;
use App\Models\Integraciones\TiendanubeVarianteProducto;
use App\Models\MovimientoStock;
use App\Models\MovimientoTesoreria;
use App\Models\PrecioProducto;
use App\Models\Presupuesto;
use App\Models\User;
use App\Models\Venta;
use App\Observers\CobroAuditoriaObserver;
use App\Observers\CompraAuditoriaObserver;
use App\Observers\CompraObserver;
use App\Observers\GastoAuditoriaObserver;
use App\Observers\MercadoLibrePublicacionProductoObserver;
use App\Observers\MovimientoStockAuditoriaObserver;
use App\Observers\MovimientoStockObserver;
use App\Observers\MovimientoTesoreriaAuditoriaObserver;
use App\Observers\PrecioProductoObserver;
use App\Observers\PresupuestoAuditoriaObserver;
use App\Observers\TiendanubeVarianteProductoObserver;
use App\Observers\VentaAuditoriaObserver;
use App\Observers\VentaObserver;
use App\Services\AuditoriaService;
use App\Services\MercadoLibre\Bot\GeneradorDeSugerencias;
use App\Services\MercadoLibre\Bot\GeneradorDeSugerenciasOpenAI;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use OpenAI;
use OpenAI\Contracts\ClientContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ClientContract::class, fn () => OpenAI::client((string) config('services.openai.api_key')));
        $this->app->bind(GeneradorDeSugerencias::class, GeneradorDeSugerenciasOpenAI::class);
        // Spec 125: clasificador del bot (OpenRouter u otra API compatible con OpenAI).
        $this->app->bind(\App\Services\MercadoLibre\Bot\ClasificadorIa::class, \App\Services\MercadoLibre\Bot\ClasificadorIaCompatibleOpenAi::class);

        // Singleton obligatorio (spec 074): el modo buffer de la auditoría es estado de
        // instancia. El importador lo enciende y el Observer que registra los eventos lo
        // lee — si cada uno resolviera su propia instancia, el buffer nunca se aplicaría.
        $this->app->singleton(AuditoriaService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fechas se guardan/procesan en UTC (config('app.timezone')); este macro es solo
        // para mostrar horas en pantalla en la timezone de Argentina, sin tocar el storage.
        Carbon::macro('local', function () {
            /** @var Carbon $this */
            return $this->copy()->setTimezone(config('app.display_timezone'));
        });

        $this->registrarGatesDePermisos();
        Venta::observe(VentaObserver::class);
        Compra::observe(CompraObserver::class);
        MovimientoStock::observe(MovimientoStockObserver::class);
        PrecioProducto::observe(PrecioProductoObserver::class);
        MercadoLibrePublicacionProducto::observe(MercadoLibrePublicacionProductoObserver::class);
        TiendanubeVarianteProducto::observe(TiendanubeVarianteProductoObserver::class);

        Venta::observe(VentaAuditoriaObserver::class);
        Presupuesto::observe(PresupuestoAuditoriaObserver::class);
        // Spec 118: cancela el seguimiento programado de un presupuesto que deja de calificar.
        Presupuesto::observe(\App\Observers\PresupuestoSeguimientoObserver::class);
        Cobro::observe(CobroAuditoriaObserver::class);
        Gasto::observe(GastoAuditoriaObserver::class);
        Compra::observe(CompraAuditoriaObserver::class);
        MovimientoTesoreria::observe(MovimientoTesoreriaAuditoriaObserver::class);
        MovimientoStock::observe(MovimientoStockAuditoriaObserver::class);
    }

    /** Admin pasa cualquier ability (research D2); el resto se resuelve contra los permisos del rol del usuario. */
    private function registrarGatesDePermisos(): void
    {
        Gate::before(function (User $user, string $ability) {
            return $user->tienePermiso($ability) ?: null;
        });
    }
}
