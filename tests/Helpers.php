<?php

use BagistoMercadoPagoPix\Models\PixPayment;
use BagistoMercadoPagoPix\Support\WebhookSignature;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Webkul\Customer\Models\Customer;

/**
 * Place an order paid by Pix through the checkout, as the cart's customer.
 */
function placePixOrder(): TestResponse
{
    $cart = test()->createCartWithItems('mercadopago_pix');

    test()->cart = $cart;

    return test()->actingAs(Customer::query()->find($cart->customer_id), 'customer')
        ->get(route('mercadopago_pix.redirect'));
}

/**
 * The only Pix charge created by the test.
 */
function onlyCharge(): PixPayment
{
    $charges = PixPayment::query()->where('order_id', '>', 0)->latest('id')->get()
        ->filter(fn ($charge) => $charge->order?->cart_id === test()->cart->id);

    expect($charges)->toHaveCount(1);

    return $charges->first();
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
        route('mercadopago_pix.webhook').'?data.id='.$dataId.'&type=order',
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
