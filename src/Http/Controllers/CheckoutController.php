<?php

namespace BagistoMercadoPagoPix\Http\Controllers;

use BagistoMercadoPagoPix\Models\Charge;
use BagistoMercadoPagoPix\Payment\MercadoPagoCard;
use BagistoMercadoPagoPix\Payment\MercadoPagoMethod;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Services\CheckoutService;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use BagistoMercadoPagoPix\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;

class CheckoutController extends Controller
{
    /**
     * Seconds between two checks with Mercado Pago started from the payment page.
     */
    public const CHECK_INTERVAL = 10;

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected ChargeRepository $chargeRepository,
        protected OrderRepository $orderRepository,
        protected CheckoutService $checkout,
        protected PaymentSettler $settler,
        protected Settings $settings,
    ) {}

    /**
     * Place the order and show its Pix code; reached from checkout once the customer places the order.
     */
    public function startPix(MercadoPagoPix $method): RedirectResponse
    {
        return $this->start($method);
    }

    /**
     * Place the order and show the card form; reached from checkout once the customer places the order.
     */
    public function startCard(MercadoPagoCard $method): RedirectResponse
    {
        return $this->start($method);
    }

    /**
     * Show the payment page; it only displays the charge and never changes it.
     */
    public function show(string $token, MercadoPagoCard $card): View
    {
        $charge = $this->findOrFail($token);

        return view($charge->isCard() ? 'mercadopago_pix::card' : 'mercadopago_pix::pix', [
            'charge' => $charge,
            'order' => $charge->order,
            'state' => $this->state($charge),
            'publicKey' => $charge->isCard() ? $this->settings->publicKey($charge->channel_code, $charge->sandbox) : null,
            'maxInstallments' => $card->maxInstallments($charge->channel_code),
            'acceptsDebit' => $card->acceptsDebit($charge->channel_code),
        ]);
    }

    /**
     * Report the charge's state to the payment page, asking Mercado Pago again at most every few seconds.
     */
    public function status(string $token): JsonResponse
    {
        $charge = $this->findOrFail($token);

        if (
            $charge->hasOpenRemoteCharge()
            && (
                ! $charge->last_checked_at
                || $charge->last_checked_at->lt(now()->subSeconds(self::CHECK_INTERVAL))
            )
        ) {
            try {
                $this->settler->sync($charge);
            } catch (Throwable $e) {
                report($e);
            }

            $charge->refresh();
        }

        return response()->json(['state' => $this->state($charge)]);
    }

    /**
     * Charge the card the customer entered; the amount is the order's, whatever the browser sends.
     */
    public function payWithCard(Request $request, string $token, MercadoPagoCard $method): JsonResponse
    {
        $charge = $this->findOrFail($token);

        abort_unless($charge->isCard(), 404);

        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'payment_method_id' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'payment_type' => [
                'required',
                Rule::in($method->acceptsDebit($charge->channel_code) ? ['credit_card', 'debit_card'] : ['credit_card']),
            ],
            'installments' => [
                'required',
                'integer',
                'min:1',
                'max:'.($request->input('payment_type') === 'debit_card' ? 1 : $method->maxInstallments($charge->channel_code)),
            ],
            'identification_type' => ['required', Rule::in(['CPF', 'CNPJ'])],
            'identification_number' => ['required', 'string', 'regex:/^\d{11}$|^\d{14}$/'],
            'last_four' => ['nullable', 'string', 'regex:/^\d{4}$/'],
        ]);

        $data['installments'] = (int) $data['installments'];

        $outcome = $this->checkout->payWithCard($charge, $data);

        if ($outcome === 'paid') {
            session()->flash('order_id', $charge->order_id);

            return response()->json([
                'state' => 'paid',
                'redirect_url' => route('shop.checkout.onepage.success'),
            ]);
        }

        if ($outcome === 'refused') {
            return response()->json([
                'state' => $this->state($charge->fresh()),
                'message' => trans('mercadopago_pix::app.shop.card-refused'),
            ], 409);
        }

        return response()->json([
            'state' => $outcome,
            'message' => trans('mercadopago_pix::app.shop.card-'.$outcome),
        ], $outcome === 'pending' ? 202 : 422);
    }

    /**
     * Cancel the order and give the customer back the cart, unless the payment has gone through or is being reviewed.
     */
    public function abandon(string $token): RedirectResponse
    {
        $charge = $this->findOrFail($token);

        $order = $charge->order;

        if (
            $charge->isPaid()
            || $order->status !== Order::STATUS_PENDING_PAYMENT
            || (
                $charge->isCard()
                && $charge->hasOpenRemoteCharge()
            )
        ) {
            return redirect()->route('mercadopago.show', $token);
        }

        $this->orderRepository->cancel($order->id);

        if ($order->fresh()->status !== Order::STATUS_CANCELED) {
            return redirect()->route('mercadopago.show', $token);
        }

        Cart::activateCart($order->cart_id);

        session()->forget('mercadopago.token');

        session()->flash('info', trans('mercadopago_pix::app.shop.abandoned'));

        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Place the order for the cart with the given method and send the customer to its payment page.
     */
    protected function start(MercadoPagoMethod $method): RedirectResponse
    {
        $cart = Cart::getCart();

        if (! $cart) {
            if ($token = session('mercadopago.token')) {
                return redirect()->route('mercadopago.show', $token);
            }

            return $this->backToCart('cart-not-found');
        }

        if (Cart::requiresSignInToCheckout()) {
            return redirect()->route('shop.checkout.onepage.index');
        }

        if (
            ! $method->isAvailable()
            || $cart->payment?->method !== $method->getCode()
            || Cart::hasError()
            || ! $this->isReadyToOrder($cart)
        ) {
            return $this->backToCart('unavailable');
        }

        try {
            $charge = $this->checkout->start($cart, $method);
        } catch (Throwable $e) {
            report($e);

            return $this->backToCart('charge-failed');
        }

        session(['mercadopago.token' => $charge->view_token]);

        return redirect()->route('mercadopago.show', $charge->view_token);
    }

    /**
     * The state the customer sees: paid, pending, awaiting_card or closed.
     */
    protected function state(Charge $charge): string
    {
        return match (true) {
            $charge->isPaid() => 'paid',
            $charge->order->status === Order::STATUS_CANCELED => 'closed',
            $charge->hasOpenRemoteCharge() => 'pending',
            $charge->acceptsCardAttempt() => 'awaiting_card',
            default => 'closed',
        };
    }

    /**
     * Whether the cart carries everything an order needs.
     */
    protected function isReadyToOrder($cart): bool
    {
        if (! $cart->billing_address) {
            return false;
        }

        if (! $cart->haveStockableItems()) {
            return true;
        }

        return $cart->shipping_address
            && $cart->selected_shipping_rate;
    }

    /**
     * Find a charge by the token in its page address.
     */
    protected function findOrFail(string $token): Charge
    {
        $charge = $this->chargeRepository->findByViewToken($token);

        abort_if(! $charge, 404);

        return $charge;
    }

    /**
     * Send the customer back to the cart with a message.
     */
    protected function backToCart(string $message): RedirectResponse
    {
        session()->flash('error', trans('mercadopago_pix::app.shop.'.$message));

        return redirect()->route('shop.checkout.cart.index');
    }
}
