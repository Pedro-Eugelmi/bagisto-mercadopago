<?php

namespace BagistoMercadoPagoPix\Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class FakeMercadoPago
{
    /**
     * Orders created so far, by id.
     */
    public array $orders = [];

    /**
     * Every request received, in order.
     */
    public array $requests = [];

    /**
     * HTTP status creating an order answers with, when not a success.
     */
    public ?int $failCreate = null;

    /**
     * Whether reading an order answers with a server error.
     */
    public bool $failRead = false;

    /**
     * Whether canceling an order answers with a server error.
     */
    public bool $failCancel = false;

    /**
     * Whether refunding an order answers with a server error.
     */
    public bool $failRefund = false;

    /**
     * Status and detail a card order is created with: approved by default.
     */
    public array $cardOutcome = ['processed', 'accredited'];

    /**
     * Fields replaced in every order created, to play a Mercado Pago that answers with something else.
     */
    public array $createOverrides = [];

    /**
     * Route the HTTP client to this fake.
     */
    public function install(): static
    {
        Http::preventStrayRequests();

        Http::fake(fn (Request $request) => $this->handle($request));

        return $this;
    }

    /**
     * Answer a request the way Mercado Pago's Orders API does.
     */
    public function handle(Request $request): PromiseInterface
    {
        $this->requests[] = $request;

        $path = parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'POST' && $path === '/v1/orders') {
            return $this->failCreate
                ? Http::response(['message' => 'rejected', 'errors' => [['code' => 'invalid_card_token']]], $this->failCreate)
                : Http::response($this->create($request->data()), 201);
        }

        if (! preg_match('#^/v1/orders/([^/]+)(?:/(cancel|refund))?$#', $path, $match)) {
            return Http::response(['message' => 'unexpected'], 400);
        }

        $id = rawurldecode($match[1]);

        $action = $match[2] ?? null;

        if (! isset($this->orders[$id])) {
            return Http::response(['message' => 'order_not_found'], 404);
        }

        return match (true) {
            $action === null && $this->failRead,
            $action === 'cancel' && $this->failCancel,
            $action === 'refund' && $this->failRefund => Http::response(['message' => 'internal_error'], 500),
            $action === 'cancel' => Http::response($this->cancel($id)),
            $action === 'refund' => Http::response($this->refund($id, $request->data())),
            default => Http::response($this->orders[$id]),
        };
    }

    /**
     * Change an order as Mercado Pago would after the customer pays, the code expires or money is refunded.
     */
    public function update(string $id, string $status, ?string $detail = null, array $overrides = []): void
    {
        $this->orders[$id] = array_replace_recursive($this->orders[$id], [
            'status' => $status,
            'status_detail' => $detail ?? $status,
            'transactions' => ['payments' => [['status' => $status, 'status_detail' => $detail ?? $status]]],
        ], $overrides);
    }

    /**
     * The only order created, failing when there is not exactly one.
     */
    public function onlyOrder(): array
    {
        expect($this->orders)->toHaveCount(1);

        return reset($this->orders);
    }

    /**
     * Requests of a given method, optionally only those whose path ends with the given text.
     */
    public function requestsOf(string $method, ?string $pathEnd = null): array
    {
        return array_values(array_filter($this->requests, fn (Request $request) => $request->method() === $method
            && ($pathEnd === null || str_ends_with(parse_url($request->url(), PHP_URL_PATH), $pathEnd))));
    }

    /**
     * Create an order: Pix waits for a transfer, a card is decided at once.
     */
    protected function create(array $body): array
    {
        $id = 'ORD'.strtoupper(Str::random(22));

        $payment = $body['transactions']['payments'][0];

        $isPix = $payment['payment_method']['id'] === 'pix';

        [$status, $detail] = $isPix ? ['action_required', 'waiting_transfer'] : $this->cardOutcome;

        $method = $isPix ? [
            'id' => 'pix',
            'type' => 'bank_transfer',
            'qr_code' => '00020126580014br.gov.bcb.pix0136'.Str::uuid().'5204000053039865802BR',
            'qr_code_base64' => base64_encode('png-bytes'),
            'ticket_url' => 'https://www.mercadopago.com.br/payments/123/ticket',
        ] : [
            'id' => $payment['payment_method']['id'],
            'type' => $payment['payment_method']['type'],
            'installments' => $payment['payment_method']['installments'],
        ];

        return $this->orders[$id] = array_replace_recursive([
            'id' => $id,
            'type' => 'online',
            'external_reference' => $body['external_reference'],
            'total_amount' => $body['total_amount'],
            'processing_mode' => 'automatic',
            'status' => $status,
            'status_detail' => $detail,
            'transactions' => [
                'payments' => [[
                    'id' => 'PAY'.strtoupper(Str::random(22)),
                    'amount' => $payment['amount'],
                    'status' => $status,
                    'status_detail' => $detail,
                    'payment_method' => $method,
                ]],
            ],
        ], $this->createOverrides);
    }

    /**
     * Cancel an unpaid order.
     */
    protected function cancel(string $id): array
    {
        $this->update($id, 'canceled', 'canceled');

        return $this->orders[$id];
    }

    /**
     * Refund an order, in full without transactions.
     */
    protected function refund(string $id, array $body): array
    {
        $partial = ! empty($body['transactions']);

        $this->update($id, $partial ? 'processed' : 'refunded', $partial ? 'partially_refunded' : 'refunded');

        return $this->orders[$id];
    }
}
