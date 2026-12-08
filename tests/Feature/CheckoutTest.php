<?php

use BagistoMercadoPagoPix\Tests\TestCase;
use Webkul\Checkout\Models\Cart;
use Webkul\Customer\Models\Customer;
use Webkul\Sales\Models\Order;

use function Pest\Laravel\get;

uses(TestCase::class);

// ============================================================================
// Creating The Charge
// ============================================================================

it('places the order as pending payment and asks Mercado Pago for a Pix code of the order total', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    $response = placePixOrder();

    $order = Order::query()->where('cart_id', $this->cart->id)->sole();

    $charge = onlyCharge();

    $response->assertRedirect(route('mercadopago_pix.show', $charge->view_token));

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->invoices)->toHaveCount(0)
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeFalse();

    $request = $mercadoPago->requestsOf('POST')[0];

    $amount = number_format((float) $order->base_grand_total, 2, '.', '');

    expect($request->header('Authorization')[0])->toBe('Bearer TEST-access-token')
        ->and($request->header('X-Idempotency-Key')[0])->toBe($charge->idempotency_key)
        ->and($request['total_amount'])->toBe($amount)
        ->and($request['external_reference'])->toBe($charge->reference)
        ->and($request['transactions']['payments'][0])->toMatchArray([
            'amount' => $amount,
            'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'],
            'expiration_time' => 'PT1H30M',
        ])
        ->and($request['payer']['email'])->toBe($order->customer_email);

    $remote = $mercadoPago->onlyOrder();

    expect($charge->mp_order_id)->toBe($remote['id'])
        ->and($charge->status)->toBe('action_required')
        ->and($charge->qr_code)->toBe($remote['transactions']['payments'][0]['payment_method']['qr_code'])
        ->and((float) $charge->amount)->toBe((float) $order->base_grand_total)
        ->and($charge->sandbox)->toBeTrue();
});

it('shows the Pix code without changing the order', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    placePixOrder();

    $charge = onlyCharge();

    get(route('mercadopago_pix.show', $charge->view_token))
        ->assertOk()
        ->assertSee($charge->qr_code)
        ->assertSee('data-state="pending"', false);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($mercadoPago->requestsOf('GET'))->toBeEmpty();
});

it('answers an unknown payment page with not found', function () {
    get(route('mercadopago_pix.show', 'not-a-token'))->assertNotFound();

    get(route('mercadopago_pix.status', 'not-a-token'))->assertNotFound();
});

it('sends the customer back to the same code instead of creating a second order', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    placePixOrder();

    $charge = onlyCharge();

    $this->get(route('mercadopago_pix.redirect'))
        ->assertRedirect(route('mercadopago_pix.show', $charge->view_token));

    expect(Order::query()->where('cart_id', $this->cart->id)->count())->toBe(1)
        ->and($mercadoPago->requestsOf('POST'))->toHaveCount(1);
});

// ============================================================================
// When The Charge Cannot Be Created
// ============================================================================

it('cancels the order and keeps the cart when Mercado Pago fails', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    $mercadoPago->failCreate = true;

    placePixOrder()
        ->assertRedirect(route('shop.checkout.cart.index'))
        ->assertSessionHas('error');

    $order = Order::query()->where('cart_id', $this->cart->id)->sole();

    expect($order->status)->toBe(Order::STATUS_CANCELED)
        ->and(onlyCharge()->status)->toBe('error')
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeTrue();
});

it('lets the customer try again after a failed attempt', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    $mercadoPago->failCreate = true;

    placePixOrder();

    $mercadoPago->failCreate = false;

    $this->get(route('mercadopago_pix.redirect'))->assertRedirect();

    $orders = Order::query()->where('cart_id', $this->cart->id)->orderBy('id')->get();

    expect($orders->pluck('status')->all())->toBe([Order::STATUS_CANCELED, Order::STATUS_PENDING_PAYMENT])
        ->and($mercadoPago->orders)->toHaveCount(1);
});

it('creates nothing when Pix is switched off', function () {
    $this->enablePix(['active' => 0]);

    $mercadoPago = $this->fakeMercadoPago();

    placePixOrder()->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::query()->where('cart_id', $this->cart->id)->exists())->toBeFalse()
        ->and($mercadoPago->requests)->toBeEmpty();
});

it('creates nothing for a cart paid with another method', function () {
    $this->enablePix();

    $mercadoPago = $this->fakeMercadoPago();

    $cart = $this->createCartWithItems('cashondelivery');

    $this->actingAs(Customer::query()->find($cart->customer_id), 'customer')
        ->get(route('mercadopago_pix.redirect'))
        ->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::query()->where('cart_id', $cart->id)->exists())->toBeFalse()
        ->and($mercadoPago->requests)->toBeEmpty();
});
