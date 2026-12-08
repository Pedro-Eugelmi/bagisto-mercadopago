<?php

namespace BagistoMercadoPagoPix\Payment;

use BagistoMercadoPagoPix\Models\Charge;

class MercadoPagoPix extends MercadoPagoMethod
{
    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'mercadopago_pix';

    /**
     * The kind of charge this method creates.
     */
    public function chargeMethod(): string
    {
        return Charge::METHOD_PIX;
    }

    /**
     * The page that creates the Pix charge once the customer places the order.
     */
    public function getRedirectUrl(): string
    {
        return route('mercadopago_pix.redirect');
    }

    /**
     * Minutes a Pix code stays payable, kept within the 30 minutes to 30 days Mercado Pago accepts.
     */
    public function expirationMinutes(?string $channelCode = null): int
    {
        return max(30, min(43200, (int) ($this->setting('expiration_minutes', $channelCode) ?: 60)));
    }
}
