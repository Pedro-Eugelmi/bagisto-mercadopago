<?php

use BagistoMercadoPagoPix\Payment\MercadoPagoCard;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Tests\TestCase;
use Webkul\Payment\Payment;

uses(TestCase::class);

// ============================================================================
// Registration
// ============================================================================

it('registers both payment methods under one Mercado Pago section', function () {
    $keys = collect(config('core'))->pluck('key');

    expect(config('payment_methods.mercadopago_pix.class'))->toBe(MercadoPagoPix::class)
        ->and(config('payment_methods.mercadopago_card.class'))->toBe(MercadoPagoCard::class)
        ->and($keys)->toContain('sales.payment_methods.mercadopago')
        ->and($keys)->not->toContain('sales.payment_methods.mercadopago_pix')
        ->and($keys)->not->toContain('sales.payment_methods.mercadopago_card');
});

it('adds only payment methods Bagisto can load to the payment method list', function () {
    foreach (config('payment_methods') as $code => $method) {
        expect($method)->toHaveKey('class', message: $code.' has no class');
    }
});

it('keeps everything switched off until the merchant turns it on', function () {
    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse()
        ->and(app(MercadoPagoCard::class)->isAvailable())->toBeFalse();
});

it('saves the secret fields as passwords so the admin never shows them', function () {
    $section = collect(config('core'))->firstWhere('key', 'sales.payment_methods.mercadopago');

    $fields = collect($section['fields'])->keyBy('name');

    foreach (['access_token', 'test_access_token', 'webhook_secret'] as $secret) {
        expect($fields[$secret]['type'])->toBe('password');
    }
});

// ============================================================================
// Checkout List
// ============================================================================

it('lists Pix and then cards at checkout, with their names and descriptions', function () {
    $this->enablePix(['title' => 'Pix na hora', 'description' => 'Pague pelo app do banco']);

    $this->enableCard(['title' => 'Cartão', 'sort' => 7]);

    $methods = collect(app(Payment::class)->getPaymentMethods())->keyBy('method');

    $codes = $methods->keys()->values();

    expect($methods['mercadopago_pix'])->toMatchArray([
        'method_title' => 'Pix na hora',
        'description' => 'Pague pelo app do banco',
        'sort' => 7.0,
    ])
        ->and($methods['mercadopago_card']['method_title'])->toBe('Cartão')
        ->and($methods['mercadopago_card']['sort'])->toBe(7.5)
        ->and($codes->search('mercadopago_pix'))->toBeLessThan($codes->search('mercadopago_card'));
});

it('lists the default names when the merchant keeps them', function () {
    $this->enablePix();

    $methods = collect(app(Payment::class)->getPaymentMethods())->keyBy('method');

    expect($methods['mercadopago_pix']['method_title'])->toBe('Pix')
        ->and($methods)->not->toHaveKey('mercadopago_card');
});

it('offers neither method while Mercado Pago itself is switched off', function () {
    $this->enablePix(['mercadopago_active' => 0]);

    $this->enableCard(['mercadopago_active' => 0]);

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse()
        ->and(app(MercadoPagoCard::class)->isAvailable())->toBeFalse()
        ->and(collect(app(Payment::class)->getPaymentMethods())->pluck('method'))->not->toContain('mercadopago_pix');
});

// ============================================================================
// Pix Availability
// ============================================================================

it('offers Pix when active with a token for the current mode', function () {
    $this->enablePix();

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeTrue();
});

it('does not offer Pix when switched off', function () {
    $this->enablePix(['active' => 0]);

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse();
});

it('does not offer Pix in test mode without a test token', function () {
    $this->enablePix(['test_access_token' => '']);

    expect(app(MercadoPagoPix::class)->isAvailable())->toBeFalse();
});

it('uses the live token outside test mode', function () {
    $this->enablePix(['sandbox' => 0, 'test_access_token' => '']);

    $pix = app(MercadoPagoPix::class);

    expect($pix->isAvailable())->toBeTrue()
        ->and($pix->settings()->accessToken())->toBe('APP_USR-live-token');
});

it('keeps the code lifetime within what Mercado Pago accepts', function (int $setting, int $minutes) {
    $this->enablePix(['expiration_minutes' => $setting]);

    expect(app(MercadoPagoPix::class)->expirationMinutes())->toBe($minutes);
})->with([
    [5, 30],
    [90, 90],
    [999999, 43200],
]);

// ============================================================================
// Card Availability
// ============================================================================

it('offers cards when active with a token and a public key', function () {
    $this->enableCard();

    expect(app(MercadoPagoCard::class)->isAvailable())->toBeTrue();
});

it('does not offer cards without the public key the card form needs', function () {
    $this->enableCard(['test_public_key' => '']);

    expect(app(MercadoPagoCard::class)->isAvailable())->toBeFalse();
});

it('does not offer cards without an access token', function () {
    $this->enableCard(['test_access_token' => '']);

    expect(app(MercadoPagoCard::class)->isAvailable())->toBeFalse();
});

it('keeps installments between one and twelve', function (mixed $setting, int $installments) {
    $this->enableCard(['max_installments' => $setting]);

    expect(app(MercadoPagoCard::class)->maxInstallments())->toBe($installments);
})->with([
    [0, 1],
    [6, 6],
    [99, 12],
]);
