<?php

namespace BagistoMercadoPagoPix\Payment;

use Webkul\Payment\Payment\Payment;

class MercadoPagoPix extends Payment
{
    /**
     * The only currency Pix charges in.
     */
    public const CURRENCY = 'BRL';

    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'mercadopago_pix';

    /**
     * The page that creates the Pix charge once the customer places the order.
     */
    public function getRedirectUrl(): string
    {
        return route('mercadopago_pix.redirect');
    }

    /**
     * Offer Pix only when it is switched on, has a token for the current mode and the store charges in reais.
     */
    public function isAvailable(): bool
    {
        return (bool) parent::isAvailable()
            && filled($this->accessToken())
            && core()->getBaseCurrencyCode() === self::CURRENCY;
    }

    /**
     * Read a setting of this method, for a given channel when one is known.
     */
    public function setting(string $field, ?string $channelCode = null): mixed
    {
        return core()->getConfigData('sales.payment_methods.'.$this->getCode().'.'.$field, $channelCode);
    }

    /**
     * Whether the channel uses Mercado Pago's test credentials.
     */
    public function isSandbox(?string $channelCode = null): bool
    {
        return (bool) $this->setting('sandbox', $channelCode);
    }

    /**
     * The access token for the channel's current mode.
     */
    public function accessToken(?string $channelCode = null, ?bool $sandbox = null): ?string
    {
        $sandbox ??= $this->isSandbox($channelCode);

        return $this->setting($sandbox ? 'test_access_token' : 'access_token', $channelCode) ?: null;
    }

    /**
     * The secret Mercado Pago signs its notices with.
     */
    public function webhookSecret(?string $channelCode = null): ?string
    {
        return $this->setting('webhook_secret', $channelCode) ?: null;
    }

    /**
     * Minutes a Pix code stays payable, kept within the 30 minutes to 30 days Mercado Pago accepts.
     */
    public function expirationMinutes(?string $channelCode = null): int
    {
        return max(30, min(43200, (int) ($this->setting('expiration_minutes', $channelCode) ?: 60)));
    }
}
