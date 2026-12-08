<?php

namespace BagistoMercadoPagoPix\Http\Controllers;

use BagistoMercadoPagoPix\Models\PixPayment;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\PixPaymentRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use BagistoMercadoPagoPix\Services\PixCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Throwable;
use Webkul\Checkout\Facades\Cart;

class PixController extends Controller
{
    /**
     * Seconds between two checks with Mercado Pago started from the payment page.
     */
    public const CHECK_INTERVAL = 10;

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected PixPaymentRepository $pixPaymentRepository,
        protected PixCheckout $checkout,
        protected PaymentSettler $settler,
        protected MercadoPagoPix $pix,
    ) {}

    /**
     * Place the order and show its Pix code; reached from checkout once the customer places the order.
     */
    public function redirect(): RedirectResponse
    {
        $cart = Cart::getCart();

        if (! $cart) {
            if ($token = session('mercadopago_pix.token')) {
                return redirect()->route('mercadopago_pix.show', $token);
            }

            return $this->backToCart('cart-not-found');
        }

        if (Cart::requiresSignInToCheckout()) {
            return redirect()->route('shop.checkout.onepage.index');
        }

        if (
            ! $this->pix->isAvailable()
            || $cart->payment?->method !== $this->pix->getCode()
            || Cart::hasError()
            || ! $this->isReadyToOrder($cart)
        ) {
            return $this->backToCart('unavailable');
        }

        try {
            $payment = $this->checkout->start($cart);
        } catch (Throwable $e) {
            report($e);

            return $this->backToCart('charge-failed');
        }

        session(['mercadopago_pix.token' => $payment->view_token]);

        return redirect()->route('mercadopago_pix.show', $payment->view_token);
    }

    /**
     * Show the Pix code; the page only displays the charge and never changes it.
     */
    public function show(string $token): View
    {
        $payment = $this->findOrFail($token);

        return view('mercadopago_pix::pix', [
            'payment' => $payment,
            'order' => $payment->order,
            'state' => $this->state($payment),
        ]);
    }

    /**
     * Report the charge's state to the payment page, asking Mercado Pago again at most every few seconds.
     */
    public function status(string $token): JsonResponse
    {
        $payment = $this->findOrFail($token);

        if (
            $payment->isOpen()
            && (
                ! $payment->last_checked_at
                || $payment->last_checked_at->lt(now()->subSeconds(self::CHECK_INTERVAL))
            )
        ) {
            try {
                $this->settler->sync($payment);
            } catch (Throwable $e) {
                report($e);
            }

            $payment->refresh();
        }

        return response()->json(['state' => $this->state($payment)]);
    }

    /**
     * The state the customer sees: paid, pending or closed.
     */
    protected function state(PixPayment $payment): string
    {
        return match (true) {
            $payment->isPaid() => 'paid',
            $payment->isOpen() => 'pending',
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
    protected function findOrFail(string $token): PixPayment
    {
        $payment = $this->pixPaymentRepository->findByViewToken($token);

        abort_if(! $payment, 404);

        return $payment;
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
