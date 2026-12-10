<?php

namespace BagistoMercadoPagoPix\Support;

class Settings
{
    /**
     * The single section where every Mercado Pago setting is saved, for Pix and cards alike.
     */
    public const KEY = 'sales.payment_methods.mercadopago';

    /**
     * Read a credential setting, for a given channel when one is known.
     */
    public function get(string $field, ?string $channelCode = null): mixed
    {
        return core()->getConfigData(self::KEY.'.'.$field, $channelCode);
    }

    /**
     * Whether the channel uses Mercado Pago's test credentials.
     */
    public function isSandbox(?string $channelCode = null): bool
    {
        return (bool) $this->get('sandbox', $channelCode);
    }

    /**
     * The secret access token for the channel's mode; it never leaves the server.
     */
    public function accessToken(?string $channelCode = null, ?bool $sandbox = null): ?string
    {
        $sandbox ??= $this->isSandbox($channelCode);

        return $this->get($sandbox ? 'test_access_token' : 'access_token', $channelCode) ?: null;
    }

    /**
     * The public key the card form in the browser uses.
     */
    public function publicKey(?string $channelCode = null, ?bool $sandbox = null): ?string
    {
        $sandbox ??= $this->isSandbox($channelCode);

        return $this->get($sandbox ? 'test_public_key' : 'public_key', $channelCode) ?: null;
    }

    /**
     * The secret Mercado Pago signs its notices with.
     */
    public function webhookSecret(?string $channelCode = null): ?string
    {
        return $this->get('webhook_secret', $channelCode) ?: null;
    }
}
