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
