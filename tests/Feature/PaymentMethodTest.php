<?php

use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Tests\TestCase;

uses(TestCase::class);

// ============================================================================
// Registration
// ============================================================================

it('registers the payment method and its settings', function () {
    expect(config('payment_methods.mercadopago_pix.class'))->toBe(MercadoPagoPix::class)
        ->and(collect(config('core'))->pluck('key'))->toContain('sales.payment_methods.mercadopago_pix');
});

it('is switched off until the merchant turns it on', function () {
    expect(config('payment_methods.mercadopago_pix.active'))->toBeFalse();
});

// ============================================================================
// Availability
// ============================================================================

it('is offered when active with a token for the current mode', function () {
    $this->enablePix();

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeTrue();
});

it('is not offered when switched off', function () {
    $this->enablePix(['active' => 0]);

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse();
});

it('is not offered in test mode without a test token', function () {
    $this->enablePix(['test_access_token' => '']);

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse();
});

it('uses the live token outside test mode', function () {
    $this->enablePix(['sandbox' => 0, 'test_access_token' => '']);

    $pix = app(MercadoPagoPix::class);

    expect($pix->isAvailable())->toBeTrue()
        ->and($pix->accessToken())->toBe('APP_USR-live-token');
});

it('keeps the code lifetime within what Mercado Pago accepts', function (int $setting, int $minutes) {
    $this->enablePix(['expiration_minutes' => $setting]);

    expect(app(MercadoPagoPix::class)->expirationMinutes())->toBe($minutes);
})->with([
    [5, 30],
    [90, 90],
    [999999, 43200],
]);
