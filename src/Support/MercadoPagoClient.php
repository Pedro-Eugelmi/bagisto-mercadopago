<?php

namespace BagistoMercadoPagoPix\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class MercadoPagoClient
{
    /**
     * Mercado Pago's API address.
     */
    public const BASE_URL = 'https://api.mercadopago.com';

    /**
     * Create an order; the same idempotency key never creates a second one.
     */
    public function createOrder(array $body, string $accessToken, string $idempotencyKey): array
    {
        return $this->request($accessToken)
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post('/v1/orders', $body)
            ->throw()
            ->json();
    }

    /**
     * Read an order as Mercado Pago holds it now.
     */
    public function getOrder(string $orderId, string $accessToken): array
    {
        return $this->request($accessToken)
            ->get('/v1/orders/'.rawurlencode($orderId))
            ->throw()
            ->json();
    }

    /**
     * Cancel an order that has not been paid.
     */
    public function cancelOrder(string $orderId, string $accessToken, string $idempotencyKey): array
    {
        return $this->request($accessToken)
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->send('POST', '/v1/orders/'.rawurlencode($orderId).'/cancel')
            ->throw()
            ->json() ?? [];
    }

    /**
     * Refund an order: all of it without transactions, or the amounts given per transaction.
     */
    public function refundOrder(string $orderId, array $transactions, string $accessToken, string $idempotencyKey): array
    {
        $request = $this->request($accessToken)->withHeaders(['X-Idempotency-Key' => $idempotencyKey]);

        $url = '/v1/orders/'.rawurlencode($orderId).'/refund';

        $response = $transactions
            ? $request->post($url, ['transactions' => $transactions])
            : $request->send('POST', $url);

        return $response->throw()->json() ?? [];
    }

    /**
     * The Mercado Pago account an access token belongs to.
     */
    public function getAccount(string $accessToken): array
    {
        return $this->request($accessToken)
            ->get('/users/me')
            ->throw()
            ->json() ?? [];
    }

    /**
     * A request authenticated with the given token.
     */
    protected function request(string $accessToken): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withToken($accessToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(20);
    }
}
