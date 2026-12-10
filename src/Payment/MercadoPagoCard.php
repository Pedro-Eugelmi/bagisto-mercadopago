<?php

namespace BagistoMercadoPagoPix\Payment;

use BagistoMercadoPagoPix\Models\Charge;

class MercadoPagoCard extends MercadoPagoMethod
{
    /**
     * Minutes an order waits for a card before it is canceled.
     */
    public const ABANDON_AFTER_MINUTES = 60;

    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'mercadopago_card';

    /**
     * The kind of charge this method creates.
     */
    public function chargeMethod(): string
    {
        return Charge::METHOD_CARD;
    }

    /**
     * The page where the customer enters the card once the order is placed.
     */
    public function getRedirectUrl(): string
    {
        return route('mercadopago_card.redirect');
    }

    /**
     * Cards also need the public key the card form runs with.
     */
    public function isAvailable(): bool
    {
        return parent::isAvailable()
            && filled($this->settings()->publicKey());
    }

    /**
     * The most installments a credit card may be split into, from 1 to 12.
     */
    public function maxInstallments(?string $channelCode = null): int
    {
        return max(1, min(12, (int) ($this->setting('max_installments', $channelCode) ?: 1)));
    }

    /**
     * Whether debit cards are taken as well as credit cards.
     */
    public function acceptsDebit(?string $channelCode = null): bool
    {
        return (bool) $this->setting('accept_debit', $channelCode);
    }

    /**
     * Cards are listed right after Pix.
     */
    protected function sortOffset(): float
    {
        return 0.5;
    }
}
