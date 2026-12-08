<?php

use BagistoMercadoPagoPix\Tests\TestCase;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderTransaction;

uses(TestCase::class);

/**
 * Place a Pix order and return the fake holding its Mercado Pago order.
 */
function pendingPixOrder(): array
{
    test()->enablePix();

    $mercadoPago = test()->fakeMercadoPago();

    placePixOrder();

    return [$mercadoPago, onlyCharge()];
}

// ============================================================================
// Payment Confirmed
// ============================================================================

it('invoices the order once Mercado Pago confirms the payment', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id)->assertOk()->assertJson(['status' => 'paid']);

    $order = $charge->order->fresh();

    expect($order->status)->toBe(Order::STATUS_PROCESSING)
        ->and($order->invoices)->toHaveCount(1)
        ->and($charge->fresh()->paid_at)->not->toBeNull()
        ->and(OrderTransaction::query()->where('order_id', $order->id)->sole()->transaction_id)->toBe($charge->mp_payment_id);

    $read = $mercadoPago->requestsOf('GET')[0];

    expect($read->url())->toEndWith('/v1/orders/'.$charge->mp_order_id)
        ->and($read->header('Authorization')[0])->toBe('Bearer TEST-access-token');
});

it('invoices only once however often the notice arrives', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'paid']);

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'already_paid']);

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'already_paid']);

    $order = $charge->order->fresh();

    expect($order->invoices)->toHaveCount(1)
        ->and(OrderTransaction::query()->where('order_id', $order->id)->count())->toBe(1);
});

it('leaves the order waiting while the payment is pending', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'pending']);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($charge->order->fresh()->invoices)->toHaveCount(0);
});

// ============================================================================
// Notices That Are Not Trusted
// ============================================================================

it('refuses a forged notice without asking Mercado Pago', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id, 'wrong-secret')->assertUnauthorized();

    postPixWebhook($charge->mp_order_id, signature: '')->assertUnauthorized();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($mercadoPago->requestsOf('GET'))->toBeEmpty();
});

it('ignores a notice about an order the store does not have', function () {
    [$mercadoPago] = pendingPixOrder();

    postPixWebhook('ORDUNKNOWN123')->assertOk()->assertJson(['status' => 'ignored']);

    expect($mercadoPago->requestsOf('GET'))->toBeEmpty();
});

it('does not invoice when Mercado Pago reports a different amount', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited', ['total_amount' => '0.01']);

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'mismatch']);

    expect($charge->order->fresh()->invoices)->toHaveCount(0)
        ->and($charge->fresh()->paid_at)->toBeNull();
});

it('does not invoice when the order belongs to another reference', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited', ['external_reference' => 'order-1-someone-else']);

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'mismatch']);

    expect($charge->order->fresh()->invoices)->toHaveCount(0);
});

it('does not invoice a payment in another currency', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited', ['currency' => 'USD']);

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'mismatch']);

    expect($charge->order->fresh()->invoices)->toHaveCount(0);
});

it('asks Mercado Pago to send the notice again when it cannot be reached', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->failRead = true;

    postPixWebhook($charge->mp_order_id)->assertServerError();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('still confirms with Mercado Pago when no webhook secret is set', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    test()->enablePix(['webhook_secret' => '']);

    postPixWebhook($charge->mp_order_id, null)->assertJson(['status' => 'pending']);

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id, null)->assertJson(['status' => 'paid']);
});

// ============================================================================
// Expired, Refunded And Late Payments
// ============================================================================

it('cancels the order when the Pix code expires unpaid', function (string $status) {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, $status, 'expired');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'canceled']);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED);
})->with(['expired', 'canceled', 'failed']);

it('tells the merchant when a paid Pix is refunded', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id);

    $mercadoPago->update($charge->mp_order_id, 'refunded', 'refunded');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'refunded']);

    postPixWebhook($charge->mp_order_id);

    expect(OrderComment::query()->where('order_id', $charge->order_id)->where('comment', 'like', '%reembols%')->count()
        + OrderComment::query()->where('order_id', $charge->order_id)->where('comment', 'like', '%refunded%')->count())->toBe(1)
        ->and($charge->order->fresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('flags a payment that arrives after the order was canceled', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'expired', 'expired');

    postPixWebhook($charge->mp_order_id);

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'paid_not_invoiced']);

    expect($charge->order->fresh()->invoices)->toHaveCount(0)
        ->and(OrderComment::query()->where('order_id', $charge->order_id)->count())->toBeGreaterThanOrEqual(2);
});
