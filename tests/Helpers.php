<?php

use BagistoMercadoPagoPix\Models\Charge;
use BagistoMercadoPagoPix\Support\WebhookSignature;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Webkul\Customer\Models\Customer;
use Webkul\Sales\Contracts\Refund;
use Webkul\Sales\Repositories\RefundRepository;

/**
 * Place a Pix order and return the fake holding its Mercado Pago order, with the charge.
 */
function pendingPixOrder(): array
{
    test()->enablePix();

    $mercadoPago = test()->fakeMercadoPago();

    placePixOrder();

    return [$mercadoPago, onlyCharge()];
}

/**
 * Place a Pix order that Mercado Pago confirmed paid and the store invoiced.
 */
function paidPixOrder(): array
{
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'paid']);

    return [$mercadoPago, $charge->fresh()];
}

/**
 * Refund through Bagisto's own refund code: every item and the shipping, or only an adjustment amount.
 */
function refundOrder(Charge $charge, ?float $adjustment = null): Refund
{
    $order = $charge->order->fresh();

    $items = $adjustment === null
        ? $order->items->mapWithKeys(fn ($item) => [$item->id => $item->qty_ordered])->all()
        : [];

    return app(RefundRepository::class)->create([
        'order_id' => $order->id,
        'refund' => [
            'items' => $items,
            'shipping' => $adjustment === null ? (float) $order->base_shipping_amount : 0,
            'adjustment_refund' => $adjustment ?? 0,
            'adjustment_fee' => 0,
        ],
    ]);
}

/**
 * Place an order paid with the given method through the checkout, as the cart's customer.
 */
function placeOrderWith(string $method): TestResponse
{
    $cart = test()->createCartWithItems($method);

    test()->cart = $cart;

    return test()->actingAs(Customer::query()->find($cart->customer_id), 'customer')
        ->get(route($method.'.redirect'));
}

/**
 * Place an order paid by Pix through the checkout.
 */
function placePixOrder(): TestResponse
{
    return placeOrderWith('mercadopago_pix');
}

/**
 * Place an order paid by card through the checkout.
 */
function placeCardOrder(): TestResponse
{
    return placeOrderWith('mercadopago_card');
}

/**
 * The only charge of the cart placed by the test.
 */
function onlyCharge(): Charge
{
    $charges = Charge::query()->latest('id')->get()
        ->filter(fn ($charge) => $charge->order?->cart_id === test()->cart->id);

    expect($charges)->toHaveCount(1);

    return $charges->first();
}

/**
 * Submit a card from the payment page, with what Mercado Pago's card form sends unless overridden.
 */
function payByCard(array $overrides = [], ?Charge $charge = null): TestResponse
{
    $charge ??= onlyCharge();

    return test()->postJson(route('mercadopago.card', $charge->view_token), array_merge([
        'token' => 'card-token-'.Str::random(8),
        'payment_method_id' => 'master',
        'payment_type' => 'credit_card',
        'installments' => 3,
        'identification_type' => 'CPF',
        'identification_number' => '12345678909',
        'last_four' => '4242',
    ], $overrides));
}

/**
 * Post a notice to the webhook, signed with the given secret the way Mercado Pago signs it.
 */
function postPixWebhook(string $orderId, ?string $secret = 'webhook-secret', ?string $signature = null): TestResponse
{
    $requestId = (string) Str::uuid();

    $ts = (string) (time() * 1000);

    $dataId = strtolower($orderId);

    $signature ??= $secret
        ? 'ts='.$ts.',v1='.hash_hmac('sha256', WebhookSignature::manifest($dataId, $requestId, $ts), $secret)
        : null;

    return test()->call(
        'POST',
        route('mercadopago.webhook').'?data.id='.$dataId.'&type=order',
        [],
        [],
        [],
        array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_X_REQUEST_ID' => $requestId,
        ]),
        json_encode(['action' => 'order.updated', 'type' => 'order', 'data' => ['id' => $orderId]]),
    );
}
