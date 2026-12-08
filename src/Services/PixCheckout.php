<?php

namespace BagistoMercadoPagoPix\Services;

use BagistoMercadoPagoPix\Models\PixPayment;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\PixPaymentRepository;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Contracts\Order as OrderContract;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class PixCheckout
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected PixPaymentRepository $pixPaymentRepository,
        protected MercadoPagoClient $client,
        protected MercadoPagoPix $pix,
    ) {}

    /**
     * Place the cart's order as pending payment and create its Pix charge, once however often the customer clicks.
     *
     * @throws PixCheckoutException When the charge cannot be created; the order is then canceled and the cart kept.
     */
    public function start(CartContract $cart): PixPayment
    {
        return Cache::lock('mercadopago_pix.cart.'.$cart->id, 30)->block(15, function () use ($cart) {
            if ($payment = $this->existingCharge($cart)) {
                return $payment;
            }

            Cart::setCart($cart);

            Cart::collectTotals();

            $cart = Cart::getCart();

            if ($cart->base_currency_code !== MercadoPagoPix::CURRENCY) {
                throw new PixCheckoutException('Pix only charges in '.MercadoPagoPix::CURRENCY.'.');
            }

            $order = $this->orderRepository->create((new OrderResource($cart))->jsonSerialize());

            $this->orderRepository->update(['status' => Order::STATUS_PENDING_PAYMENT], $order->id);

            $payment = $this->createCharge($this->orderRepository->find($order->id));

            Cart::deActivateCart();

            return $payment;
        });
    }

    /**
     * The charge an earlier click already created for this cart, unless that attempt failed.
     */
    protected function existingCharge(CartContract $cart): ?PixPayment
    {
        $order = $this->orderRepository->findWhere([
            ['cart_id', '=', $cart->id],
            ['status', '<>', Order::STATUS_CANCELED],
        ])->last();

        if (! $order) {
            return null;
        }

        $payment = $this->pixPaymentRepository->findOneWhere(['order_id' => $order->id]);

        if (! $payment?->mp_order_id) {
            throw new PixCheckoutException('The cart already has an order without a Pix charge.');
        }

        return $payment;
    }

    /**
     * Ask Mercado Pago for the Pix charge of an order, canceling the order when it cannot be created.
     */
    protected function createCharge(OrderContract $order): PixPayment
    {
        $channelCode = core()->getCurrentChannelCode();

        $sandbox = $this->pix->isSandbox($channelCode);

        $minutes = $this->pix->expirationMinutes($channelCode);

        $payment = $this->pixPaymentRepository->create([
            'order_id' => $order->id,
            'channel_code' => $channelCode,
            'reference' => 'order-'.$order->id.'-'.Str::lower(Str::random(10)),
            'idempotency_key' => (string) Str::uuid(),
            'view_token' => Str::random(48),
            'status' => 'creating',
            'amount' => $order->base_grand_total,
            'currency' => MercadoPagoPix::CURRENCY,
            'sandbox' => $sandbox,
        ]);

        try {
            $response = $this->client->createOrder(
                $this->requestBody($order, $payment, $minutes),
                (string) $this->pix->accessToken($channelCode, $sandbox),
                $payment->idempotency_key,
            );

            if (empty($response['id'])) {
                throw new PixCheckoutException('Mercado Pago answered without an order id.');
            }
        } catch (Throwable $e) {
            $payment->update(['status' => 'error']);

            $this->orderRepository->cancel($order->id);

            throw new PixCheckoutException('The Pix charge could not be created.', previous: $e);
        }

        $transaction = data_get($response, 'transactions.payments.0', []);

        $payment->update([
            'mp_order_id' => $response['id'],
            'mp_payment_id' => $transaction['id'] ?? null,
            'status' => $response['status'] ?? 'action_required',
            'status_detail' => $response['status_detail'] ?? null,
            'qr_code' => data_get($transaction, 'payment_method.qr_code'),
            'qr_code_base64' => data_get($transaction, 'payment_method.qr_code_base64') ?: null,
            'ticket_url' => data_get($transaction, 'payment_method.ticket_url'),
            'expires_at' => $this->expiresAt($transaction, $minutes),
        ]);

        return $payment;
    }

    /**
     * The order Mercado Pago is asked to create, with the amount taken from the placed order.
     */
    protected function requestBody(OrderContract $order, PixPayment $payment, int $minutes): array
    {
        $amount = number_format((float) $order->base_grand_total, 2, '.', '');

        return [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'external_reference' => $payment->reference,
            'total_amount' => $amount,
            'payer' => array_filter([
                'email' => $order->customer_email,
                'first_name' => $order->customer_first_name,
                'last_name' => $order->customer_last_name,
            ]),
            'transactions' => [
                'payments' => [[
                    'amount' => $amount,
                    'payment_method' => [
                        'id' => 'pix',
                        'type' => 'bank_transfer',
                    ],
                    'expiration_time' => self::isoDuration($minutes),
                ]],
            ],
        ];
    }

    /**
     * When the code stops being payable, as Mercado Pago reports it or as requested.
     */
    protected function expiresAt(array $transaction, int $minutes): Carbon
    {
        $reported = $transaction['date_of_expiration'] ?? null;

        try {
            return $reported ? Carbon::parse($reported) : now()->addMinutes($minutes);
        } catch (Throwable) {
            return now()->addMinutes($minutes);
        }
    }

    /**
     * Write a number of minutes as an ISO 8601 duration, such as P1DT2H30M.
     */
    public static function isoDuration(int $minutes): string
    {
        $days = intdiv($minutes, 1440);

        $hours = intdiv($minutes % 1440, 60);

        $rest = $minutes % 60;

        $time = ($hours ? $hours.'H' : '').($rest ? $rest.'M' : '');

        return 'P'.($days ? $days.'D' : '').($time ? 'T'.$time : '');
    }
}
