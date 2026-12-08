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
     * Whether creating an order answers with a server error.
     */
    public bool $failCreate = false;

    /**
     * Whether reading an order answers with a server error.
     */
    public bool $failRead = false;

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
                ? Http::response(['message' => 'internal_error'], 500)
                : Http::response($this->create($request->data()), 201);
        }

        if ($request->method() === 'GET' && str_starts_with($path, '/v1/orders/')) {
            $order = $this->orders[rawurldecode(substr($path, strlen('/v1/orders/')))] ?? null;

            return match (true) {
                $this->failRead => Http::response(['message' => 'internal_error'], 500),
                $order === null => Http::response(['message' => 'order_not_found'], 404),
                default => Http::response($order),
            };
        }

        return Http::response(['message' => 'unexpected'], 400);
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
     * Requests of a given method.
     */
    public function requestsOf(string $method): array
    {
        return array_values(array_filter($this->requests, fn (Request $request) => $request->method() === $method));
    }

    /**
     * Create an order waiting for a Pix transfer.
     */
    protected function create(array $body): array
    {
        $id = 'ORD'.strtoupper(Str::random(22));

        $payment = $body['transactions']['payments'][0];

        return $this->orders[$id] = [
            'id' => $id,
            'type' => 'online',
            'external_reference' => $body['external_reference'],
            'total_amount' => $body['total_amount'],
            'processing_mode' => 'automatic',
            'status' => 'action_required',
            'status_detail' => 'waiting_transfer',
            'transactions' => [
                'payments' => [[
                    'id' => 'PAY'.strtoupper(Str::random(22)),
                    'amount' => $payment['amount'],
                    'status' => 'action_required',
                    'status_detail' => 'waiting_transfer',
                    'payment_method' => [
                        'id' => 'pix',
                        'type' => 'bank_transfer',
                        'qr_code' => '00020126580014br.gov.bcb.pix0136'.Str::uuid().'5204000053039865802BR',
                        'qr_code_base64' => base64_encode('png-bytes'),
                        'ticket_url' => 'https://www.mercadopago.com.br/payments/123/ticket',
                    ],
                ]],
            ],
        ];
    }
}
