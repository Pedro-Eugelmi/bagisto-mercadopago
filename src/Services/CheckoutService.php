<?php

namespace BagistoMercadoPagoPix\Services;

use BagistoMercadoPagoPix\Exceptions\CheckoutException;
use BagistoMercadoPagoPix\Mail\PixCodeNotification;
use BagistoMercadoPagoPix\Models\Charge;
use BagistoMercadoPagoPix\Payment\MercadoPagoMethod;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use BagistoMercadoPagoPix\Support\Settings;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Contracts\Order as OrderContract;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;

class CheckoutService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected ChargeRepository $chargeRepository,
        protected MercadoPagoClient $client,
        protected Settings $settings,
        protected PaymentSettler $settler,
    ) {}

    /**
     * Place the cart's order as pending payment with its charge, once however often the customer clicks.
     *
     * A Pix code is created at once; a card order waits for the customer to enter the card.
     *
     * @throws CheckoutException When the Pix code cannot be created; the order is then canceled and the cart kept.
     */
    public function start(CartContract $cart, MercadoPagoMethod $method): Charge
    {
        return Cache::lock('mercadopago.cart.'.$cart->id, 30)->block(15, function () use ($cart, $method) {
            if ($charge = $this->existingCharge($cart)) {
                return $charge;
            }

            Cart::setCart($cart);

            Cart::collectTotals();

            $cart = Cart::getCart();

            if ($cart->base_currency_code !== MercadoPagoMethod::CURRENCY) {
                throw new CheckoutException('Mercado Pago only charges in '.MercadoPagoMethod::CURRENCY.'.');
            }

            $order = $this->orderRepository->create((new OrderResource($cart))->jsonSerialize());

            $this->orderRepository->update(['status' => Order::STATUS_PENDING_PAYMENT], $order->id);

            $order = $this->orderRepository->find($order->id);

            $charge = $this->chargeRepository->create([
                'order_id' => $order->id,
                'channel_code' => core()->getCurrentChannelCode(),
                'method' => $method->chargeMethod(),
                'reference' => $this->newReference($order),
                'idempotency_key' => (string) Str::uuid(),
                'view_token' => Str::random(48),
                'status' => $method instanceof MercadoPagoPix ? 'creating' : 'awaiting_card',
                'amount' => $order->base_grand_total,
                'currency' => MercadoPagoMethod::CURRENCY,
                'sandbox' => $this->settings->isSandbox(),
            ]);

            if ($method instanceof MercadoPagoPix) {
                $this->createPixCode($order, $charge, $method);
            }

            Cart::deActivateCart();

            if ($charge->isPix()) {
                $this->sendPixCode($charge);
            }

            return $charge;
        });
    }

    /**
     * Charge a card tokenized in the customer's browser for the order total, never for an amount the browser sends.
     *
     * Returns paid, pending (Mercado Pago is still reviewing it), declined or error.
     */
    public function payWithCard(Charge $charge, array $card): string
    {
        return Cache::lock('mercadopago.charge.'.$charge->id, 60)->block(15, function () use ($charge, $card) {
            $charge = $this->chargeRepository->find($charge->id);

            $order = $this->orderRepository->find($charge->order_id);

            if (
                $order->status !== Order::STATUS_PENDING_PAYMENT
                || ! $charge->acceptsCardAttempt()
            ) {
                return 'refused';
            }

            $charge->update([
                'reference' => $this->newReference($order),
                'idempotency_key' => (string) Str::uuid(),
                'mp_order_id' => null,
                'mp_payment_id' => null,
                'status' => 'creating',
                'status_detail' => null,
                'payment_type' => $card['payment_type'],
                'installments' => $card['installments'],
                'card_last_four' => $card['last_four'] ?? null,
            ]);

            try {
                $response = $this->client->createOrder(
                    $this->cardRequestBody($order, $charge, $card),
                    (string) $this->settings->accessToken($charge->channel_code, $charge->sandbox),
                    $charge->idempotency_key,
                );
            } catch (RequestException $e) {
                $charge->update([
                    'status' => $e->response->clientError() ? 'failed' : 'error',
                    'status_detail' => $e->response->json('errors.0.code') ?? $e->response->json('message'),
                ]);

                report($e);

                return $e->response->clientError() ? 'declined' : 'error';
            } catch (Throwable $e) {
                $charge->update(['status' => 'error']);

                report($e);

                return 'error';
            }

            $transaction = data_get($response, 'transactions.payments.0', []);

            $charge->update([
                'mp_order_id' => $response['id'] ?? null,
                'mp_payment_id' => $transaction['id'] ?? null,
            ]);

            if (! $charge->mp_order_id) {
                $charge->update(['status' => 'error']);

                return 'error';
            }

            $outcome = $this->settler->apply($charge, $response);

            if ($outcome === 'declined') {
                $this->settler->addComment($order, trans('mercadopago_pix::app.comments.card-declined', [
                    'detail' => $charge->fresh()->status_detail ?: '-',
                ]));
            }

            return match ($outcome) {
                'paid', 'already_paid', 'paid_not_invoiced' => 'paid',
                'pending' => 'pending',
                'declined' => 'declined',
                default => 'error',
            };
        });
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

    /**
     * The charge an earlier click already created for this cart, unless that attempt failed.
     */
    protected function existingCharge(CartContract $cart): ?Charge
    {
        $order = $this->orderRepository->findWhere([
            ['cart_id', '=', $cart->id],
            ['status', '<>', Order::STATUS_CANCELED],
        ])->last();

        if (! $order) {
            return null;
        }

        $charge = $this->chargeRepository->findForOrder($order->id);

        if (
            ! $charge
            || (
                $charge->isPix()
                && ! $charge->mp_order_id
            )
        ) {
            throw new CheckoutException('The cart already has an order without a usable charge.');
        }

        return $charge;
    }

    /**
     * Ask Mercado Pago for the Pix code of an order, canceling the order when it cannot be created.
     */
    protected function createPixCode(OrderContract $order, Charge $charge, MercadoPagoPix $method): void
    {
        $minutes = $method->expirationMinutes($charge->channel_code);

        try {
            $response = $this->client->createOrder(
                $this->pixRequestBody($order, $charge, $minutes),
                (string) $this->settings->accessToken($charge->channel_code, $charge->sandbox),
                $charge->idempotency_key,
            );

            if (empty($response['id'])) {
                throw new CheckoutException('Mercado Pago answered without an order id.');
            }
        } catch (Throwable $e) {
            $charge->update(['status' => 'error']);

            $this->orderRepository->cancel($order->id);

            throw new CheckoutException('The Pix code could not be created.', previous: $e);
        }

        $transaction = data_get($response, 'transactions.payments.0', []);

        $charge->update([
            'mp_order_id' => $response['id'],
            'mp_payment_id' => $transaction['id'] ?? null,
            'status' => $response['status'] ?? 'action_required',
            'status_detail' => $response['status_detail'] ?? null,
            'payment_type' => 'pix',
            'qr_code' => data_get($transaction, 'payment_method.qr_code'),
            'qr_code_base64' => data_get($transaction, 'payment_method.qr_code_base64') ?: null,
            'ticket_url' => data_get($transaction, 'payment_method.ticket_url'),
            'expires_at' => $this->expiresAt($transaction, $minutes),
        ]);
    }

    /**
     * E-mail the Pix code and its page, so a customer who closes the page can still pay; a mail failure never stops checkout.
     */
    protected function sendPixCode(Charge $charge): void
    {
        try {
            Mail::send(new PixCodeNotification($charge));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The Pix order Mercado Pago is asked to create, with the amount taken from the placed order.
     */
    protected function pixRequestBody(OrderContract $order, Charge $charge, int $minutes): array
    {
        $amount = $this->amount($charge);

        return [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'external_reference' => $charge->reference,
            'total_amount' => $amount,
            'payer' => $this->payer($order),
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
     * The card order Mercado Pago is asked to create; only the token, card brand, type, installments and tax id come from the browser.
     */
    protected function cardRequestBody(OrderContract $order, Charge $charge, array $card): array
    {
        $amount = $this->amount($charge);

        return [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'external_reference' => $charge->reference,
            'total_amount' => $amount,
            'payer' => array_merge($this->payer($order), [
                'identification' => [
                    'type' => $card['identification_type'],
                    'number' => $card['identification_number'],
                ],
            ]),
            'transactions' => [
                'payments' => [[
                    'amount' => $amount,
                    'payment_method' => [
                        'id' => $card['payment_method_id'],
                        'type' => $card['payment_type'],
                        'token' => $card['token'],
                        'installments' => $card['installments'],
                    ],
                ]],
            ],
        ];
    }

    /**
     * The buyer as the order records them.
     */
    protected function payer(OrderContract $order): array
    {
        return array_filter([
            'email' => $order->customer_email,
            'first_name' => $order->customer_first_name,
            'last_name' => $order->customer_last_name,
        ]);
    }

    /**
     * The charge amount in the two-decimal form Mercado Pago expects.
     */
    protected function amount(Charge $charge): string
    {
        return number_format((float) $charge->amount, 2, '.', '');
    }

    /**
     * A reference no other attempt has used.
     */
    protected function newReference(OrderContract $order): string
    {
        return 'order-'.$order->id.'-'.Str::lower(Str::random(10));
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
}
