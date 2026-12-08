<?php

namespace BagistoMercadoPagoPix\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PaymentActionRefused extends RuntimeException
{
    /**
     * Send the merchant back with the reason instead of an error page; nothing was changed.
     */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return redirect()->back()->with('error', $this->getMessage());
    }
}
