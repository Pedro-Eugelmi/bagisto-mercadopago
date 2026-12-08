<?php

use BagistoMercadoPagoPix\Mail\PixCodeNotification;
use BagistoMercadoPagoPix\Payment\MercadoPagoCard;
use BagistoMercadoPagoPix\Tests\TestCase;
use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

uses(TestCase::class);

/**
 * Place a card order waiting for the card and return the fake and the charge.
 */
function awaitingCardOrder(array $settings = []): array
{
    test()->enableCard($settings);

    $mercadoPago = test()->fakeMercadoPago();

    placeCardOrder();

    return [$mercadoPago, onlyCharge()];
}

// ============================================================================
// Placing The Order
// ============================================================================

it('places the order as pending payment and waits for the card without calling Mercado Pago', function () {
    Mail::fake();

    $this->enableCard();

    $mercadoPago = $this->fakeMercadoPago();

    $response = placeCardOrder();

    $charge = onlyCharge();

    $response->assertRedirect(route('mercadopago.show', $charge->view_token));

    expect($charge->order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($charge->status)->toBe('awaiting_card')
        ->and($charge->isCard())->toBeTrue()
        ->and(Cart::query()->find($this->cart->id)->is_active)->toBeFalse()
        ->and($mercadoPago->requests)->toBeEmpty();

    Mail::assertNotQueued(PixCodeNotification::class);
});

it('shows the card form with the public key and never the access token', function () {
    [, $charge] = awaitingCardOrder(['access_token' => 'APP_USR-secret-live', 'test_access_token' => 'TEST-secret-test']);

    get(route('mercadopago.show', $charge->view_token))
        ->assertOk()
        ->assertSee('data-state="awaiting_card"', false)
        ->assertSee('TEST-public-key')
        ->assertDontSee('TEST-secret-test')
        ->assertDontSee('APP_USR-secret-live')
        ->assertDontSee('webhook-secret');
});

// ============================================================================
// Paying
// ============================================================================

it('invoices the order when Mercado Pago approves the card', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    payByCard()
        ->assertOk()
        ->assertJson(['state' => 'paid', 'redirect_url' => route('shop.checkout.onepage.success')]);

    $order = $charge->order->fresh();

    $charge->refresh();

    expect($order->status)->toBe(Order::STATUS_PROCESSING)
        ->and($order->invoices)->toHaveCount(1)
        ->and($charge->isPaid())->toBeTrue()
        ->and($charge->installments)->toBe(3)
        ->and($charge->card_last_four)->toBe('4242');

    $request = $mercadoPago->requestsOf('POST')[0];

    $amount = number_format((float) $order->base_grand_total, 2, '.', '');

    expect($request->header('Authorization')[0])->toBe('Bearer TEST-access-token')
        ->and($request->header('X-Idempotency-Key')[0])->toBe($charge->idempotency_key)
        ->and($request['total_amount'])->toBe($amount)
        ->and($request['external_reference'])->toBe($charge->reference)
        ->and($request['payer']['email'])->toBe($order->customer_email)
        ->and($request['payer']['identification'])->toBe(['type' => 'CPF', 'number' => '12345678909'])
        ->and($request['transactions']['payments'][0]['amount'])->toBe($amount)
        ->and($request['transactions']['payments'][0]['payment_method'])->toMatchArray([
            'id' => 'master',
            'type' => 'credit_card',
            'installments' => 3,
        ]);
});

it('charges the order total whatever amount the browser sends, and never forwards raw card data', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    payByCard([
        'amount' => '0.01',
        'transaction_amount' => '0.01',
        'total_amount' => '0.01',
        'card_number' => '5031433215406351',
        'security_code' => '123',
    ])->assertOk();

    $request = $mercadoPago->requestsOf('POST')[0];

    expect($request['total_amount'])->toBe(number_format((float) $charge->amount, 2, '.', ''))
        ->and($request->body())->not->toContain('5031433215406351')
        ->and($request->body())->not->toContain('security_code')
        ->and($request['transactions']['payments'][0]['amount'])->toBe($request['total_amount']);
});

it('takes a debit card in a single payment', function () {
    [$mercadoPago] = awaitingCardOrder();

    payByCard(['payment_method_id' => 'debmaster', 'payment_type' => 'debit_card', 'installments' => 1])->assertOk();

    expect($mercadoPago->requestsOf('POST')[0]['transactions']['payments'][0]['payment_method'])->toMatchArray([
        'type' => 'debit_card',
        'installments' => 1,
    ]);
});

// ============================================================================
// Declined Cards And Retries
// ============================================================================

it('keeps the order open after a declined card and lets the customer try another one', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    $mercadoPago->cardOutcome = ['failed', 'cc_rejected_insufficient_amount'];

    payByCard()->assertStatus(422)->assertJson(['state' => 'declined']);

    $first = $charge->fresh();

    expect($first->order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($first->acceptsCardAttempt())->toBeTrue()
        ->and(OrderComment::query()->where('order_id', $charge->order_id)->where('comment', 'like', '%cc_rejected_insufficient_amount%')->exists())->toBeTrue();

    $mercadoPago->cardOutcome = ['processed', 'accredited'];

    payByCard()->assertOk()->assertJson(['state' => 'paid']);

    $second = $charge->fresh();

    $posts = $mercadoPago->requestsOf('POST');

    expect($posts)->toHaveCount(2)
        ->and($posts[0]->header('X-Idempotency-Key')[0])->not->toBe($posts[1]->header('X-Idempotency-Key')[0])
        ->and($posts[0]['external_reference'])->not->toBe($posts[1]['external_reference'])
        ->and($second->reference)->toBe($posts[1]['external_reference'])
        ->and($second->order->invoices)->toHaveCount(1);
});

it('treats a card Mercado Pago rejects outright as declined', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    $mercadoPago->failCreate = 400;

    payByCard()->assertStatus(422)->assertJson(['state' => 'declined']);

    expect($charge->fresh()->acceptsCardAttempt())->toBeTrue()
        ->and($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('lets the customer try again when Mercado Pago fails', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    $mercadoPago->failCreate = 500;

    payByCard()->assertStatus(422)->assertJson(['state' => 'error']);

    expect($charge->fresh()->acceptsCardAttempt())->toBeTrue();

    $mercadoPago->failCreate = null;

    payByCard()->assertOk();

    expect($charge->order->fresh()->invoices)->toHaveCount(1);
});

// ============================================================================
// Card Data That Is Not Accepted
// ============================================================================

it('refuses card data outside the store settings without calling Mercado Pago', function (array $card) {
    [$mercadoPago, $charge] = awaitingCardOrder();

    payByCard($card)->assertUnprocessable();

    expect($mercadoPago->requests)->toBeEmpty()
        ->and($charge->fresh()->status)->toBe('awaiting_card');
})->with([
    'more installments than allowed' => [['installments' => 7]],
    'no installments' => [['installments' => 0]],
    'debit card in installments' => [['payment_type' => 'debit_card', 'installments' => 3]],
    'another payment type' => [['payment_type' => 'account_money']],
    'odd card brand' => [['payment_method_id' => 'master;drop table']],
    'short tax id' => [['identification_number' => '123']],
    'unknown document' => [['identification_type' => 'RG']],
    'no card token' => [['token' => '']],
]);

it('refuses a debit card when the store takes only credit', function () {
    [$mercadoPago] = awaitingCardOrder(['accept_debit' => 0]);

    payByCard(['payment_type' => 'debit_card', 'installments' => 1])->assertUnprocessable();

    expect($mercadoPago->requests)->toBeEmpty();
});

it('answers a card for a Pix charge or an unknown page with not found', function () {
    [$mercadoPago, $charge] = pendingPixOrder();

    payByCard(charge: $charge)->assertNotFound();

    $this->postJson(route('mercadopago.card', 'not-a-token'), [])->assertNotFound();

    expect($mercadoPago->requestsOf('POST'))->toHaveCount(1);
});

// ============================================================================
// Paying Twice
// ============================================================================

it('never charges a paid order again', function () {
    [$mercadoPago] = awaitingCardOrder();

    payByCard()->assertOk();

    payByCard()->assertStatus(409)->assertJson(['state' => 'paid']);

    expect($mercadoPago->requestsOf('POST'))->toHaveCount(1);
});

it('takes no other card while Mercado Pago is reviewing one, and invoices once the review approves it', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    $mercadoPago->cardOutcome = ['action_required', 'pending_review_manual'];

    payByCard()->assertStatus(202)->assertJson(['state' => 'pending']);

    payByCard()->assertStatus(409)->assertJson(['state' => 'pending']);

    $this->post(route('mercadopago.abandon', $charge->view_token))
        ->assertRedirect(route('mercadopago.show', $charge->view_token));

    expect($mercadoPago->requestsOf('POST'))->toHaveCount(1)
        ->and($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    $charge->refresh();

    $mercadoPago->update($charge->mp_order_id, 'processed', 'accredited');

    postPixWebhook($charge->mp_order_id)->assertJson(['status' => 'paid']);

    expect($charge->order->fresh()->invoices)->toHaveCount(1);
});

it('does not invoice when Mercado Pago answers with another amount', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    $mercadoPago->createOverrides = ['total_amount' => '0.01'];

    payByCard()->assertStatus(422)->assertJson(['state' => 'error']);

    expect($charge->order->fresh()->invoices)->toHaveCount(0)
        ->and($charge->fresh()->isPaid())->toBeFalse();
});

// ============================================================================
// Abandoned Card Orders
// ============================================================================

it('cancels a card order nobody paid within the hour and returns its stock', function () {
    [$mercadoPago, $charge] = awaitingCardOrder();

    travel(MercadoPagoCard::ABANDON_AFTER_MINUTES - 5)->minutes();

    artisan('mercadopago:sync')->assertSuccessful();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    travel(10)->minutes();

    artisan('mercadopago:sync')->assertSuccessful();

    expect($charge->order->fresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and($mercadoPago->requests)->toBeEmpty();
});
