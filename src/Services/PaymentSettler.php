<?php

namespace BagistoMercadoPagoPix\Services;

use BagistoMercadoPagoPix\Models\PixPayment;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\PixPaymentRepository;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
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
     * Create a new service instance.
     */
    public function __construct(
        protected PixPaymentRepository $pixPaymentRepository,
        protected OrderRepository $orderRepository,
        protected InvoiceRepository $invoiceRepository,
        protected OrderTransactionRepository $orderTransactionRepository,
        protected OrderCommentRepository $orderCommentRepository,
        protected MercadoPagoClient $client,
        protected MercadoPagoPix $pix,
    ) {}

    /**
     * Read the charge from Mercado Pago and bring the order in line with it; nothing else ever marks an order paid.
     */
    public function sync(PixPayment $payment): string
    {
        if (! $payment->mp_order_id) {
            return 'not_created';
        }

        $accessToken = $this->pix->accessToken($payment->channel_code, $payment->sandbox);

        if (! $accessToken) {
            return 'no_credentials';
        }

        return $this->apply($payment, $this->client->getOrder($payment->mp_order_id, $accessToken));
    }

    /**
     * Apply an order as Mercado Pago reported it, holding a lock so two notices never settle a charge twice.
     */
    protected function apply(PixPayment $payment, array $remote): string
    {
        return DB::transaction(function () use ($payment, $remote) {
            $payment = $this->pixPaymentRepository->lockForUpdate($payment->id);

            if (! $this->matches($payment, $remote)) {
                Log::warning('Mercado Pago Pix: the order Mercado Pago returned does not match the charge.', [
                    'charge' => $payment->id,
                    'order_id' => $payment->order_id,
                ]);

                $payment->update(['last_checked_at' => now()]);

                return 'mismatch';
            }

            $status = (string) ($remote['status'] ?? '');

            $payment->fill([
                'status' => $status,
                'status_detail' => $remote['status_detail'] ?? null,
                'last_checked_at' => now(),
            ]);

            $outcome = match (true) {
                $status === 'processed' => $this->settlePaid($payment),
                in_array($status, self::CLOSED_STATUSES, true) => $this->settleClosed($payment),
                in_array($status, self::REVERSED_STATUSES, true) => $this->noteReversal($payment, $status),
                default => 'pending',
            };

            $payment->save();

            return $outcome;
        });
    }

    /**
     * Whether the remote order is this charge, for its full amount in reais.
     */
    protected function matches(PixPayment $payment, array $remote): bool
    {
        $currency = $remote['currency'] ?? $remote['currency_id'] ?? MercadoPagoPix::CURRENCY;

        return strcasecmp((string) ($remote['id'] ?? ''), (string) $payment->mp_order_id) === 0
            && ($remote['external_reference'] ?? null) === $payment->reference
            && isset($remote['total_amount'])
            && round((float) $remote['total_amount'], 2) === round((float) $payment->amount, 2)
            && strtoupper((string) $currency) === MercadoPagoPix::CURRENCY;
    }

    /**
     * Invoice the order the first time the money is confirmed.
     */
    protected function settlePaid(PixPayment $payment): string
    {
        if ($payment->isPaid()) {
            return 'already_paid';
        }

        $payment->paid_at = now();

        $order = $this->orderRepository->find($payment->order_id);

        if (! $order->canInvoice()) {
            $this->addComment($order, trans('mercadopago_pix::app.comments.paid-not-invoiced'));

            return 'paid_not_invoiced';
        }

        $invoice = $this->invoiceRepository->create($this->invoiceData($order), null, Order::STATUS_PROCESSING);

        $this->orderTransactionRepository->create([
            'transaction_id' => $payment->mp_payment_id ?: $payment->mp_order_id,
            'status' => 'processed',
            'type' => 'pix',
            'payment_method' => 'mercadopago_pix',
            'order_id' => $order->id,
            'invoice_id' => $invoice->id,
            'amount' => $order->base_grand_total,
            'data' => json_encode([
                'mercadopago_order_id' => $payment->mp_order_id,
                'mercadopago_payment_id' => $payment->mp_payment_id,
                'sandbox' => $payment->sandbox,
            ]),
        ]);

        $this->addComment($order, trans('mercadopago_pix::app.comments.paid', ['id' => $payment->mp_order_id]));

        return 'paid';
    }

    /**
     * Cancel an order still waiting for a Pix code that can no longer be paid.
     */
    protected function settleClosed(PixPayment $payment): string
    {
        $order = $this->orderRepository->find($payment->order_id);

        if (
            $payment->isPaid()
            || $order->status !== Order::STATUS_PENDING_PAYMENT
        ) {
            return 'closed';
        }

        $this->orderRepository->cancel($order->id);

        $this->addComment($order, trans('mercadopago_pix::app.comments.closed', ['status' => $payment->status]));

        return 'canceled';
    }

    /**
     * Tell the merchant the payment was taken back; the refund itself is recorded in the admin.
     */
    protected function noteReversal(PixPayment $payment, string $status): string
    {
        $order = $this->orderRepository->find($payment->order_id);

        $this->addComment($order, trans('mercadopago_pix::app.comments.'.str_replace('_', '-', $status), ['id' => $payment->mp_order_id]));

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

    /**
     * Add a note for the merchant, unless the same note is already on the order.
     */
    protected function addComment(OrderContract $order, string $comment): void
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
}
