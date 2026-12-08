@component('shop::emails.layout')
    @php($order = $charge->order)

    <div style="margin-bottom: 34px;">
        <span style="font-size: 22px; font-weight: 600; color: #121A26">
            @lang('mercadopago_pix::app.emails.pix-title')
        </span>

        <p style="font-size: 16px; color: #5E5E5E; line-height: 24px;">
            @lang('shop::app.emails.dear', ['customer_name' => $order->customer_full_name]),
        </p>

        <p style="font-size: 16px; color: #5E5E5E; line-height: 24px;">
            @lang('mercadopago_pix::app.emails.pix-body', [
                'id' => $order->increment_id,
                'amount' => core()->formatBasePrice($charge->amount),
            ])
        </p>

        @if ($charge->expires_at)
            <p style="font-size: 16px; color: #5E5E5E; line-height: 24px;">
                @lang('mercadopago_pix::app.shop.expires', ['date' => $charge->expires_at->timezone(config('app.timezone'))->format('d/m/Y H:i')])
            </p>
        @endif

        <p style="margin: 24px 0;">
            <a
                href="{{ route('mercadopago.show', $charge->view_token) }}"
                style="display: inline-block; padding: 14px 28px; border-radius: 8px; background: #060C3B; color: #FFFFFF; font-weight: 600; text-decoration: none;"
            >
                @lang('mercadopago_pix::app.emails.pix-button')
            </a>
        </p>

        @if ($charge->qr_code)
            <p style="font-size: 14px; color: #5E5E5E;">@lang('mercadopago_pix::app.shop.copy-paste')</p>

            <p style="font-size: 12px; word-break: break-all; padding: 12px; border: 1px solid #E9E9E9; border-radius: 8px;">{{ $charge->qr_code }}</p>
        @endif
    </div>
@endcomponent
