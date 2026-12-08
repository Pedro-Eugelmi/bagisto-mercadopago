<?php

namespace BagistoMercadoPagoPix\Listeners;

use BagistoMercadoPagoPix\Exceptions\PaymentActionRefused;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use BagistoMercadoPagoPix\Support\Settings;
use Throwable;
use Webkul\Sales\Contracts\Order as OrderContract;
use Webkul\Sales\Models\Order;

class OrderCancellation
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
     * Before an order is canceled, ask Mercado Pago whether it was paid: a paid order is invoiced and the cancellation stopped.
     *
     * @throws PaymentActionRefused When the order turns out to be paid, or Mercado Pago cannot be reached to tell.
     */
    public function before(OrderContract $order): void
    {
        $charge = $this->chargeRepository->findForOrder($order->id);

        if (
            $this->settler->isSettling()
            || ! $charge?->hasOpenRemoteCharge()
        ) {
            return;
        }

        try {
            $this->settler->sync($charge);
        } catch (Throwable $e) {
            report($e);

            throw new PaymentActionRefused(trans('mercadopago_pix::app.admin.cancel-unreachable'), previous: $e);
        }

        if ($charge->fresh()->isPaid()) {
            throw new PaymentActionRefused(trans('mercadopago_pix::app.admin.cancel-paid'));
        }
    }

    /**
     * Once an order is canceled, cancel its charge at Mercado Pago so the code or card attempt can no longer be paid.
     */
    public function after(OrderContract $order): void
    {
        $charge = $this->chargeRepository->findForOrder($order->id);

        if (
            $this->settler->isSettling()
            || ! $charge?->hasOpenRemoteCharge()
            || $order->fresh()->status !== Order::STATUS_CANCELED
        ) {
            return;
        }

        try {
            $response = $this->client->cancelOrder(
                $charge->mp_order_id,
                (string) $this->settings->accessToken($charge->channel_code, $charge->sandbox),
                'cancel-'.$charge->mp_order_id,
            );

            $charge->update([
                'status' => $response['status'] ?? 'canceled',
                'status_detail' => $response['status_detail'] ?? null,
            ]);

            $this->settler->addComment($order, trans('mercadopago_pix::app.comments.remote-canceled', ['id' => $charge->mp_order_id]));
        } catch (Throwable $e) {
            report($e);

            $this->settler->addComment($order, trans('mercadopago_pix::app.comments.remote-cancel-failed', ['id' => $charge->mp_order_id]));
        }
    }
}
