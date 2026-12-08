<?php

namespace BagistoMercadoPagoPix\Payment;

use BagistoMercadoPagoPix\Support\Settings;
use Webkul\Payment\Payment\Payment;

abstract class MercadoPagoMethod extends Payment
{
    /**
     * The only currency these methods charge in.
     */
    public const CURRENCY = 'BRL';

    /**
     * The kind of charge this method creates.
     */
    abstract public function chargeMethod(): string;

    /**
     * Offer the method only when it is switched on, the credentials for the current mode are saved and the store charges in reais.
     */
    public function isAvailable(): bool
    {
        return (bool) parent::isAvailable()
            && filled($this->settings()->accessToken())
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
     * The shared Mercado Pago credentials.
     */
    public function settings(): Settings
    {
        return app(Settings::class);
    }
}
