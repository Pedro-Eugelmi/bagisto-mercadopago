<?php

namespace BagistoMercadoPagoPix\Providers;

use BagistoMercadoPagoPix\Console\SyncCharges;
use BagistoMercadoPagoPix\Listeners\OrderCancellation;
use BagistoMercadoPagoPix\Listeners\RefundToMercadoPago;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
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

        $this->app->singleton(PaymentSettler::class);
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

        Event::listen('sales.order.cancel.before', [OrderCancellation::class, 'before']);

        Event::listen('sales.order.cancel.after', [OrderCancellation::class, 'after']);

        Event::listen('sales.refund.save.after', [RefundToMercadoPago::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCharges::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('mercadopago:sync')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
