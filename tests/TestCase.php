<?php

namespace BagistoMercadoPagoPix\Tests;

use BagistoMercadoPagoPix\Providers\MercadoPagoPixServiceProvider;
use BagistoMercadoPagoPix\Tests\Support\FakeMercadoPago;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BagistoTestCase;
use Webkul\Admin\Tests\Concerns\AdminTestBench;
use Webkul\Core\Models\CoreConfig;
use Webkul\Payment\Tests\Concerns\ProvidePaymentHelpers;

abstract class TestCase extends BagistoTestCase
{
    use AdminTestBench, ProvidePaymentHelpers;

    /**
     * Settings shared by Pix and cards; any other setting a test names belongs to the method it enables.
     */
    public const SHARED_FIELDS = ['sort', 'sandbox', 'access_token', 'test_access_token', 'public_key', 'test_public_key', 'webhook_secret'];

    /**
     * Boot the Bagisto install the tests run in, with this module registered and its tables up to date.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $app->register(MercadoPagoPixServiceProvider::class);

        $app['router']->getRoutes()->refreshNameLookups();

        $app['router']->getRoutes()->refreshActionLookups();

        if (! Schema::hasTable('mercadopago_charges')) {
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
     * Turn Mercado Pago and Pix on in test mode with working credentials; overrides name a shared setting or a Pix one.
     */
    public function enablePix(array $overrides = []): void
    {
        $this->saveSettings('pix', ['active' => 1, 'expiration_minutes' => 90], $overrides);
    }

    /**
     * Turn Mercado Pago and cards on in test mode with working credentials; overrides name a shared setting or a card one.
     */
    public function enableCard(array $overrides = []): void
    {
        $this->saveSettings('card', ['active' => 1, 'max_installments' => 6, 'accept_debit' => 1], $overrides);
    }

    /**
     * Answer every call to Mercado Pago from memory; any other outgoing request fails the test.
     */
    public function fakeMercadoPago(): FakeMercadoPago
    {
        return (new FakeMercadoPago)->install();
    }

    /**
     * Start every test with no Mercado Pago settings, whatever the install's database holds; the test's transaction puts them back.
     */
    protected function setUp(): void
    {
        parent::setUp();

        CoreConfig::query()->where('code', 'like', 'sales.payment_methods.mercadopago%')->delete();
    }

    /**
     * Save the shared settings and a method's own ones in the single Mercado Pago section, Mercado Pago itself switched on.
     */
    protected function saveSettings(string $method, array $defaults, array $overrides): void
    {
        $values = array_merge([
            'sandbox' => 1,
            'test_access_token' => 'TEST-access-token',
            'access_token' => 'APP_USR-live-token',
            'test_public_key' => 'TEST-public-key',
            'public_key' => 'APP_USR-public-key',
            'webhook_secret' => 'webhook-secret',
            'mercadopago_active' => 1,
        ], $defaults, $overrides);

        $settings = [];

        foreach ($values as $field => $value) {
            $name = match (true) {
                $field === 'mercadopago_active' => 'active',
                in_array($field, self::SHARED_FIELDS, true) => $field,
                default => $method.'_'.$field,
            };

            $settings['sales.payment_methods.mercadopago.'.$name] = $value;
        }

        $this->setConfig($settings);
    }
}
