<?php

namespace BagistoMercadoPagoPix\Http\Controllers;

use BagistoMercadoPagoPix\Payment\MercadoPagoPix;
use BagistoMercadoPagoPix\Repositories\PixPaymentRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use BagistoMercadoPagoPix\Support\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

class WebhookController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected PixPaymentRepository $pixPaymentRepository,
        protected PaymentSettler $settler,
        protected MercadoPagoPix $pix,
    ) {}

    /**
     * Take a notice from Mercado Pago as a cue to ask it about the order; the notice's content is never trusted.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $type = $request->input('type', $request->query('type'));

        $dataId = $request->query('data_id') ?? $request->input('data.id');

        if (
            ($type !== null && $type !== 'order')
            || blank($dataId)
        ) {
            return response()->json(['status' => 'ignored']);
        }

        $payment = $this->pixPaymentRepository->findByMercadoPagoOrderId((string) $dataId);

        if (! $payment) {
            return response()->json(['status' => 'ignored']);
        }

        $secret = $this->pix->webhookSecret($payment->channel_code);

        if (! $secret) {
            Log::warning('Mercado Pago Pix: no webhook secret is set, so notices are not authenticated.');
        } elseif (! WebhookSignature::isValid(
            $request->header('x-signature'),
            $request->header('x-request-id'),
            $request->query('data_id') ?? (string) $dataId,
            $secret,
        )) {
            return response()->json(['status' => 'invalid_signature'], 401);
        }

        try {
            $outcome = $this->settler->sync($payment);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['status' => 'error'], 500);
        }

        return response()->json(['status' => $outcome]);
    }
}
