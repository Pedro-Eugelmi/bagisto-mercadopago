<?php

namespace BagistoMercadoPagoPix\Tests;

use BagistoMercadoPagoPix\Providers\MercadoPagoPixServiceProvider;
use BagistoMercadoPagoPix\Tests\Support\FakeMercadoPago;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BagistoTestCase;
use Webkul\Payment\Tests\Concerns\ProvidePaymentHelpers;

abstract class TestCase extends BagistoTestCase
{
    use ProvidePaymentHelpers;

    /**
     * Boot the Bagisto install the tests run in, with this module registered and its table created.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $app->register(MercadoPagoPixServiceProvider::class);

        $app['router']->getRoutes()->refreshNameLookups();

        $app['router']->getRoutes()->refreshActionLookups();

        if (! Schema::hasTable('mercadopago_pix_payments')) {
            Artisan::call('migrate', [
                '--path' => dirname(__DIR__).'/src/Database/Migrations',
                '--realpath' => true,
                '--force' => true,
                '--no-interaction' => true,
            ]);
        }

        return $app;
    }

    /**
     * Turn Pix on in test mode with a token and a webhook secret.
     */
    public function enablePix(array $overrides = []): void
    {
        $settings = [];

        foreach (array_merge([
            'active' => 1,
            'sandbox' => 1,
            'test_access_token' => 'TEST-access-token',
            'access_token' => 'APP_USR-live-token',
            'webhook_secret' => 'webhook-secret',
            'expiration_minutes' => 90,
        ], $overrides) as $field => $value) {
            $settings['sales.payment_methods.mercadopago_pix.'.$field] = $value;
        }

        $this->setConfig($settings);
    }

    /**
     * Answer every call to Mercado Pago from memory; any other outgoing request fails the test.
     */
    public function fakeMercadoPago(): FakeMercadoPago
    {
        return (new FakeMercadoPago)->install();
    }
}
