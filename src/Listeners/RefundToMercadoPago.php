<?php

namespace BagistoMercadoPagoPix\Listeners;

use BagistoMercadoPagoPix\Exceptions\PaymentActionRefused;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use BagistoMercadoPagoPix\Support\Settings;
use Throwable;
use Webkul\Sales\Contracts\Refund as RefundContract;

class RefundToMercadoPago
{
    /**
     * Create a new listener instance.
     */
    public function __construct(
        protected ChargeRepository $chargeRepository,
        protected PaymentSettler $settler,
        protected MercadoPagoClient $client,
        protected Settings $settings,
    ) {}

    /**
     * Send a refund created in the store to Mercado Pago; it runs inside the refund's transaction, so a failure records nothing.
     *
     * @throws PaymentActionRefused When Mercado Pago does not take the refund.
     */
    public function handle(RefundContract $refund): void
    {
        $charge = $this->chargeRepository->findForOrder($refund->order_id);

        if (! $charge?->isPaid()) {
            return;
        }

        $charge = $this->chargeRepository->lockForUpdate($charge->id);

        $amount = round((float) $refund->base_grand_total, 2);

        $already = round((float) $charge->refunded_amount, 2);

        $paid = round((float) $charge->amount, 2);

        if ($amount <= 0) {
            return;
        }

        if ($amount > round($paid - $already, 2)) {
            throw new PaymentActionRefused(trans('mercadopago_pix::app.admin.refund-too-large'));
        }

        $isFull = $already == 0
            && $amount == $paid;

        $transactions = $isFull ? [] : [[
            'id' => $charge->mp_payment_id,
            'amount' => number_format($amount, 2, '.', ''),
        ]];

        try {
            $this->client->refundOrder(
                $charge->mp_order_id,
                $transactions,
                (string) $this->settings->accessToken($charge->channel_code, $charge->sandbox),
                'refund-'.$charge->mp_order_id.'-'.(int) round($already * 100).'-'.(int) round($amount * 100),
            );
        } catch (Throwable $e) {
            report($e);

            throw new PaymentActionRefused(trans('mercadopago_pix::app.admin.refund-failed'), previous: $e);
        }

        $charge->update(['refunded_amount' => round($already + $amount, 2)]);

        $this->settler->addComment($refund->order, trans('mercadopago_pix::app.comments.refunded-from-store', [
            'amount' => core()->formatBasePrice($amount),
            'id' => $charge->mp_order_id,
        ]));
    }
}
