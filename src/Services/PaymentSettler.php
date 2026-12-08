<?php

namespace BagistoMercadoPagoPix\Services;

use BagistoMercadoPagoPix\Models\Charge;
use BagistoMercadoPagoPix\Payment\MercadoPagoMethod;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use BagistoMercadoPagoPix\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Sales\Contracts\Order as OrderContract;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;

class PaymentSettler
{
    /**
     * Mercado Pago statuses that end a charge without payment.
     */
    public const CLOSED_STATUSES = ['canceled', 'failed', 'expired'];

    /**
     * Mercado Pago statuses that take back money already paid.
     */
    public const REVERSED_STATUSES = ['refunded', 'charged_back'];

    /**
     * Whether this service is canceling an order itself, so the cancel listeners stand aside.
     */
    protected bool $settling = false;

    /**
     * Create a new service instance.
     */
    public function __construct(
        protected ChargeRepository $chargeRepository,
        protected OrderRepository $orderRepository,
        protected InvoiceRepository $invoiceRepository,
        protected OrderTransactionRepository $orderTransactionRepository,
        protected OrderCommentRepository $orderCommentRepository,
        protected MercadoPagoClient $client,
        protected Settings $settings,
    ) {}

    /**
     * Read the charge from Mercado Pago and bring the order in line with it; nothing else ever marks an order paid.
     */
    public function sync(Charge $charge): string
    {
        if (! $charge->mp_order_id) {
            return 'not_created';
        }

        $accessToken = $this->settings->accessToken($charge->channel_code, $charge->sandbox);

        if (! $accessToken) {
            return 'no_credentials';
        }

        return $this->apply($charge, $this->client->getOrder($charge->mp_order_id, $accessToken));
    }

    /**
     * Apply an order exactly as Mercado Pago's API returned it to this server, holding a lock so it is settled once.
     */
    public function apply(Charge $charge, array $remote): string
    {
        return DB::transaction(function () use ($charge, $remote) {
            $charge = $this->chargeRepository->lockForUpdate($charge->id);

            if (! $this->matches($charge, $remote)) {
                Log::warning('Mercado Pago: the order Mercado Pago returned does not match the charge.', [
                    'charge' => $charge->id,
                    'order_id' => $charge->order_id,
                ]);

                $charge->update(['last_checked_at' => now()]);

                return 'mismatch';
            }

            $status = (string) ($remote['status'] ?? '');

            $charge->fill([
                'status' => $status,
                'status_detail' => $remote['status_detail'] ?? null,
                'last_checked_at' => now(),
            ]);

            $outcome = match (true) {
                $status === 'processed' => $this->settlePaid($charge),
                in_array($status, self::CLOSED_STATUSES, true) => $this->settleClosed($charge),
                in_array($status, self::REVERSED_STATUSES, true) => $this->noteReversal($charge, $status),
                default => 'pending',
            };

            $charge->save();

            return $outcome;
        });
    }

    /**
     * Whether the listeners on order cancellation should stand aside.
     */
    public function isSettling(): bool
    {
        return $this->settling;
    }

    /**
     * Add a note for the merchant, unless the same note is already on the order.
     */
    public function addComment(OrderContract $order, string $comment): void
    {
        if ($this->orderCommentRepository->findOneWhere(['order_id' => $order->id, 'comment' => $comment])) {
            return;
        }

        $this->orderCommentRepository->create([
            'order_id' => $order->id,
            'comment' => $comment,
            'customer_notified' => 0,
        ]);
    }

    /**
     * Whether the remote order is this charge, for its full amount in reais.
     */
    protected function matches(Charge $charge, array $remote): bool
    {
        $currency = $remote['currency'] ?? $remote['currency_id'] ?? MercadoPagoMethod::CURRENCY;

        return strcasecmp((string) ($remote['id'] ?? ''), (string) $charge->mp_order_id) === 0
            && ($remote['external_reference'] ?? null) === $charge->reference
            && isset($remote['total_amount'])
            && round((float) $remote['total_amount'], 2) === round((float) $charge->amount, 2)
            && strtoupper((string) $currency) === MercadoPagoMethod::CURRENCY;
    }

    /**
     * Invoice the order the first time the money is confirmed.
     */
    protected function settlePaid(Charge $charge): string
    {
        if ($charge->isPaid()) {
            return 'already_paid';
        }

        $charge->paid_at = now();

        $order = $this->orderRepository->find($charge->order_id);

        if (! $order->canInvoice()) {
            $this->addComment($order, trans('mercadopago_pix::app.comments.paid-not-invoiced'));

            return 'paid_not_invoiced';
        }

        $invoice = $this->invoiceRepository->create($this->invoiceData($order), null, Order::STATUS_PROCESSING);

        $this->orderTransactionRepository->create([
            'transaction_id' => $charge->mp_payment_id ?: $charge->mp_order_id,
            'status' => 'processed',
            'type' => $charge->payment_type ?: $charge->method,
            'payment_method' => $order->payment->method,
            'order_id' => $order->id,
            'invoice_id' => $invoice->id,
            'amount' => $order->base_grand_total,
            'data' => json_encode([
                'mercadopago_order_id' => $charge->mp_order_id,
                'mercadopago_payment_id' => $charge->mp_payment_id,
                'installments' => $charge->installments,
                'sandbox' => $charge->sandbox,
            ]),
        ]);

        $this->addComment($order, trans('mercadopago_pix::app.comments.paid', ['id' => $charge->mp_order_id]));

        return 'paid';
    }

    /**
     * End an unpaid charge: an expired Pix cancels its order, a declined card leaves it open for another card.
     */
    protected function settleClosed(Charge $charge): string
    {
        if ($charge->isCard()) {
            return 'declined';
        }

        $order = $this->orderRepository->find($charge->order_id);

        if (
            $charge->isPaid()
            || $order->status !== Order::STATUS_PENDING_PAYMENT
        ) {
            return 'closed';
        }

        $this->settling = true;

        try {
            $this->orderRepository->cancel($order->id);
        } finally {
            $this->settling = false;
        }

        $this->addComment($order, trans('mercadopago_pix::app.comments.closed', ['status' => $charge->status]));

        return 'canceled';
    }

    /**
     * Tell the merchant about money taken back outside the store; a refund made from the store is already recorded.
     */
    protected function noteReversal(Charge $charge, string $status): string
    {
        if (
            $status === 'refunded'
            && round((float) $charge->refunded_amount, 2) >= round((float) $charge->amount, 2)
        ) {
            return 'refund_recorded';
        }

        $order = $this->orderRepository->find($charge->order_id);

        $this->addComment($order, trans('mercadopago_pix::app.comments.'.str_replace('_', '-', $status), ['id' => $charge->mp_order_id]));

        return $status;
    }

    /**
     * Invoice every item still to be invoiced.
     */
    protected function invoiceData(OrderContract $order): array
    {
        $data = ['order_id' => $order->id];

        foreach ($order->items as $item) {
            $data['invoice']['items'][$item->id] = $item->qty_to_invoice;
        }

        return $data;
    }
}
