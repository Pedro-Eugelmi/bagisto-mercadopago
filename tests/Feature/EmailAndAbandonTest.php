<?php

use BagistoMercadoPagoPix\Mail\PixCodeNotification;
use BagistoMercadoPagoPix\Tests\TestCase;
use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;
use Webkul\Sales\Models\Order;

uses(TestCase::class);

// ============================================================================
// Pix Code By E-mail
// ============================================================================

it('e-mails the Pix code and its page to the customer', function () {
    Mail::fake();

    [, $charge] = pendingPixOrder();

    Mail::assertQueued(PixCodeNotification::class, function (PixCodeNotification $mail) use ($charge) {
        return $mail->charge->is($charge)
            && $mail->hasTo($charge->order->customer_email);
    });

    $html = (new PixCodeNotification($charge))->render();

    expect($html)->toContain($charge->qr_code)
        ->and($html)->toContain(route('mercadopago.show', $charge->view_token))
        ->and($html)->not->toContain('TEST-access-token');
});

it('sends no e-mail when the Pix code could not be created', function () {
    Mail::fake();

    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    $mercadoPago->failCreate = 500;

    placePixOrder();

    Mail::assertNotQueued(PixCodeNotification::class);
});

// ============================================================================
// Giving Up On A Payment
// ============================================================================

it('cancels an unpaid Pix order, cancels the code at Mercado Pago and gives the cart back', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $this->post(route('mercadopago.abandon', $charge->view_token))
        ->assertRedirect(route('shop.checkout.cart.index'));

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeTrue()
        ->and($mercadoPago->requestsOf('POST', '/cancel'))->toHaveCount(1);
});

it('keeps a paid order when the customer tries to give up on it', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    $this->post(route('mercadopago.abandon', $charge->view_token))
        ->assertRedirect(route('mercadopago.show', $charge->view_token));

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeFalse();
});

it('keeps the order when the customer paid the code just before giving up', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    $this->post(route('mercadopago.abandon', $charge->view_token))->assertRedirect();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and($charge->order->fresh()->invoices)->toHaveCount(1)
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeFalse();
});

it('gives the cart back for a card order nobody paid', function () {
    $this->enableCard();

    $mercadoPago = $this->fakeMercadoPago();

    placeCardOrder();

    $charge = onlyCharge();

    $this->post(route('mercadopago.abandon', $charge->view_token))
        ->assertRedirect(route('shop.checkout.cart.index'));

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeTrue()
        ->and($mercadoPago->requests)->toBeEmpty();
});
