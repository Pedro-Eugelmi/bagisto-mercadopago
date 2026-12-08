<?php

use BagistoMercadoPagoPix\Exceptions\PaymentActionRefused;
use BagistoMercadoPagoPix\Listeners\RefundToMercadoPago;
use BagistoMercadoPagoPix\Tests\TestCase;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\Refund;
use Webkul\Sales\Repositories\OrderRepository;

uses(TestCase::class);

// ============================================================================
// Canceling From The Admin
// ============================================================================

it('cancels the Pix code at Mercado Pago when the store cancels the order', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $this->loginAsAdmin();

    $this->post(route('admin.sales.orders.cancel', $charge->order_id))
        ->assertRedirect(route('admin.sales.orders.view', $charge->order_id))
        ->assertSessionHas('success');

    $cancel = $mercadoPago->requestsOf('POST', '/cancel');

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and($cancel)->toHaveCount(1)
        ->and($cancel[0]->url())->toEndWith('/v1/orders/'.$charge->mp_order_id.'/cancel')
        ->and($cancel[0]->header('X-Idempotency-Key')[0])->toBe('cancel-'.$charge->mp_order_id)
        ->and($cancel[0]->header('Authorization')[0])->toBe('Bearer TEST-access-token')
        ->and($charge->fresh()->status)->toBe('canceled')
        ->and($charge->fresh()->hasOpenRemoteCharge())->toBeFalse();
});

it('invoices instead of canceling when Mercado Pago says the order was already paid', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    $this->loginAsAdmin();

    $this->from(route('admin.sales.orders.view', $charge->order_id))
        ->post(route('admin.sales.orders.cancel', $charge->order_id))
        ->assertRedirect(route('admin.sales.orders.view', $charge->order_id))
        ->assertSessionHas('error', trans('mercadopago_pix::app.admin.cancel-paid'));

    $order = $charge->order->fresh();

    expect($order->status)->toBe(Order::STATUS_PROCESSING)
        ->and($order->invoices)->toHaveCount(1)
        ->and($order->items->sum('qty_canceled'))->toEqual(0)
        ->and($charge->fresh()->isPaid())->toBeTrue()
        ->and($mercadoPago->requestsOf('POST', '/cancel'))->toBeEmpty();
});

it('refuses to cancel while Mercado Pago cannot say whether the order was paid', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->failRead = true;

    expect(fn () => app(OrderRepository::class)->cancel($charge->order_id, force: true))
        ->toThrow(PaymentActionRefused::class);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($mercadoPago->requestsOf('POST', '/cancel'))->toBeEmpty();
});

it('still cancels the order and tells the merchant when Mercado Pago does not take the cancel', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->failCancel = true;

    app(OrderRepository::class)->cancel($charge->order_id, force: true);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and(OrderComment::query()->where('order_id', $charge->order_id)->where('comment', 'like', '%'.$charge->mp_order_id.'%')->exists())->toBeTrue();
});

it('does not call Mercado Pago again when the order is canceled because the code expired', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $mercadoPago->update($charge->mp_order_id, 'expired', 'expired');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'canceled']);

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and($mercadoPago->requestsOf('POST', '/cancel'))->toBeEmpty();
});

it('cancels a card order waiting for a card without calling Mercado Pago', function () {
    $this->enableCard();

    $mercadoPago = $this->fakeMercadoPago();

    placeCardOrder();

    app(OrderRepository::class)->cancel(onlyCharge()->order_id, force: true);

    expect(onlyCharge()->order->status)->toBe(Order::STATUS_CANCELED)
        ->and($mercadoPago->requests)->toBeEmpty();
});

// ============================================================================
// Refunds From The Admin
// ============================================================================

it('refunds the whole payment at Mercado Pago when the store refunds the whole order', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    $refund = refundOrder($charge);

    $request = $mercadoPago->requestsOf('POST', '/refund');

    $cents = (int) round((float) $charge->amount * 100);

    expect((float) $refund->base_grand_total)->toEqual((float) $charge->amount)
        ->and($request)->toHaveCount(1)
        ->and($request[0]->url())->toEndWith('/v1/orders/'.$charge->mp_order_id.'/refund')
        ->and($request[0]->body())->toBe('')
        ->and($request[0]->header('X-Idempotency-Key')[0])->toBe('refund-'.$charge->mp_order_id.'-0-'.$cents)
        ->and((float) $charge->fresh()->refunded_amount)->toEqual((float) $charge->amount);
});

it('does not add a second note when Mercado Pago reports the refund the store made', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    refundOrder($charge);

    $notes = OrderComment::query()->where('order_id', $charge->order_id)->count();

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'refund_recorded']);

    expect(OrderComment::query()->where('order_id', $charge->order_id)->count())->toBe($notes);
});

it('sends a partial refund as an amount on the payment, with a key of its own each time', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    refundOrder($charge, 10);

    refundOrder($charge, 5);

    $requests = $mercadoPago->requestsOf('POST', '/refund');

    expect($requests)->toHaveCount(2)
        ->and($requests[0]['transactions'])->toBe([['id' => $charge->mp_payment_id, 'amount' => '10.00']])
        ->and($requests[1]['transactions'])->toBe([['id' => $charge->mp_payment_id, 'amount' => '5.00']])
        ->and($requests[0]->header('X-Idempotency-Key')[0])->toBe('refund-'.$charge->mp_order_id.'-0-1000')
        ->and($requests[1]->header('X-Idempotency-Key')[0])->toBe('refund-'.$charge->mp_order_id.'-1000-500')
        ->and((float) $charge->fresh()->refunded_amount)->toEqual(15.0);
});

it('records no refund in the store when Mercado Pago does not take it', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    $mercadoPago->failRefund = true;

    expect(fn () => refundOrder($charge, 10))->toThrow(PaymentActionRefused::class);

    expect(Refund::query()->where('order_id', $charge->order_id)->count())->toBe(0)
        ->and((float) $charge->fresh()->refunded_amount)->toEqual(0.0);
});

it('refuses to refund more than was paid without calling Mercado Pago', function () {
    [$mercadoPago, $charge] = paidPixOrder();

    expect(fn () => refundOrder($charge, (float) $charge->amount + 1))->toThrow(PaymentActionRefused::class);

    expect($mercadoPago->requestsOf('POST', '/refund'))->toBeEmpty()
        ->and(Refund::query()->where('order_id', $charge->order_id)->count())->toBe(0);
});

it('sends nothing to Mercado Pago for an order it was not paid through', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    $refund = new Refund(['order_id' => $charge->order_id]);

    $refund->base_grand_total = 10;

    app(RefundToMercadoPago::class)->handle($refund);

    expect($mercadoPago->requestsOf('POST', '/refund'))->toBeEmpty();
});
