<?php

use BagistoMercadoPagoPix\Http\Controllers\PixController;
use BagistoMercadoPagoPix\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Webkul\Sales\Models\Order;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

uses(TestCase::class);

// ============================================================================
// Payment Page Status
// ============================================================================

it('reports a pending payment without changing the order', function () {
    test()->enablePix();

    $mercadoPago = test()->fakeMercadoPago();

    placePixOrder();

    $charge = onlyCharge();

    get(route('mercadopago_pix.status', $charge->view_token))->assertOk()->assertJson(['state' => 'pending']);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($mercadoPago->requestsOf('GET'))->toHaveCount(1);
});

it('confirms with Mercado Pago from the payment page, at most every few seconds', function () {
    test()->enablePix();

    $mercadoPago = test()->fakeMercadoPago();

    placePixOrder();

    $charge = onlyCharge();

    get(route('mercadopago_pix.status', $charge->view_token))->assertJson(['state' => 'pending']);

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    get(route('mercadopago_pix.status', $charge->view_token))->assertJson(['state' => 'pending']);

    expect($mercadoPago->requestsOf('GET'))->toHaveCount(1);

    travel(PixController::CHECK_INTERVAL + 1)->seconds();

    get(route('mercadopago_pix.status', $charge->view_token))->assertJson(['state' => 'paid']);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PROCESSING);

    get(route('mercadopago_pix.show', $charge->view_token))->assertSee('data-state="paid"', false);
});

// ============================================================================
// Scheduled Check
// ============================================================================

it('settles open charges whose notice was lost', function () {
    test()->enablePix();

    $mercadoPago = test()->fakeMercadoPago();

    placePixOrder();

    $charge = onlyCharge();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    artisan('mercadopago-pix:sync')->assertSuccessful();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and($charge->fresh()->isOpen())->toBeFalse();
});

it('is scheduled every five minutes', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command ?? '', 'mercadopago-pix:sync'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('*/5 * * * *');
});
