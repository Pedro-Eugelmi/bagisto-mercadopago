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
     * The kind of charge this method creates, which also prefixes its settings in the Mercado Pago section.
     */
    abstract public function chargeMethod(): string;

    /**
     * Offer the method only when Mercado Pago and the method are switched on, the credentials for the current mode are saved and the store charges in reais.
     */
    public function isAvailable(): bool
    {
        return (bool) $this->settings()->get('active')
            && (bool) $this->setting('active')
            && filled($this->settings()->accessToken())
            && core()->getBaseCurrencyCode() === self::CURRENCY;
    }

    /**
     * Read the method's settings from the single Mercado Pago section, as Bagisto's checkout asks for them.
     *
     * @param  string  $field
     */
    public function getConfigData($field): mixed
    {
        return $this->setting($field);
    }

    /**
     * The method's place in checkout: Mercado Pago's position, Pix first and cards right after it.
     */
    public function getSortOrder(): float
    {
        return (float) $this->settings()->get('sort') + $this->sortOffset();
    }

    /**
     * Read a setting of this method from the Mercado Pago section, for a given channel when one is known.
     */
    public function setting(string $field, ?string $channelCode = null): mixed
    {
        return $this->settings()->get($this->chargeMethod().'_'.$field, $channelCode);
    }

    /**
     * The shared Mercado Pago settings.
     */
    public function settings(): Settings
    {
        return app(Settings::class);
    }

    /**
     * How far after Mercado Pago's position this method is listed.
     */
    protected function sortOffset(): float
    {
        return 0;
    }
}
