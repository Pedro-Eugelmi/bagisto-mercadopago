<?php

namespace BagistoMercadoPagoPix\Providers;

use BagistoMercadoPagoPix\Console\SyncPixPayments;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class MercadoPagoPixServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/payment-methods.php', 'payment_methods');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/system.php', 'core');
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__).'/Routes/web.php');

        $this->loadMigrationsFrom(dirname(__DIR__).'/Database/Migrations');

        $this->loadTranslationsFrom(dirname(__DIR__).'/Resources/lang', 'mercadopago_pix');

        $this->loadViewsFrom(dirname(__DIR__).'/Resources/views', 'mercadopago_pix');

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPixPayments::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('mercadopago-pix:sync')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
