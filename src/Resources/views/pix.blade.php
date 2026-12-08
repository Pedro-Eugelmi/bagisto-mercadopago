<x-shop::layouts
    :has-header="true"
    :has-feature="false"
    :has-footer="true"
>
    <x-slot:title>
        @lang('mercadopago_pix::app.shop.title')
    </x-slot>

    <div
        class="container mt-8 px-15 max-lg:px-8"
        id="mercadopago-pix"
        data-state="{{ $state }}"
        data-status-url="{{ route('mercadopago.status', $charge->view_token) }}"
        v-pre
    >
        <div class="mx-auto grid max-w-xl justify-items-center gap-5 rounded-2xl border border-zinc-200 p-8 text-center max-md:p-5">
            <h1 class="text-2xl font-medium">@lang('mercadopago_pix::app.shop.title')</h1>

            <p class="text-zinc-500">
                @lang('mercadopago_pix::app.shop.order', ['id' => $order->increment_id])
                &middot;
                @lang('mercadopago_pix::app.shop.amount'): {{ core()->formatBasePrice($charge->amount) }}
            </p>

            @if ($state === 'paid')
                <p class="text-xl font-medium text-green-700">@lang('mercadopago_pix::app.shop.paid')</p>
            @elseif ($state === 'closed')
                <p class="text-xl font-medium text-red-700">@lang('mercadopago_pix::app.shop.closed')</p>
            @else
                <p>@lang('mercadopago_pix::app.shop.scan')</p>

                @if ($charge->qr_code_base64)
                    <img
                        class="h-64 w-64"
                        src="data:image/png;base64,{{ $charge->qr_code_base64 }}"
                        alt="QR code Pix"
                    >
                @endif

                @if ($charge->qr_code)
                    <p class="text-sm text-zinc-500">@lang('mercadopago_pix::app.shop.copy-paste')</p>

                    <textarea
                        class="w-full rounded-lg border border-zinc-200 p-3 text-xs"
                        rows="4"
                        readonly
                        data-pix-code
                    >{{ $charge->qr_code }}</textarea>

                    <button
                        type="button"
                        class="primary-button"
                        data-pix-copy
                        data-copied="@lang('mercadopago_pix::app.shop.copied')"
                    >
                        @lang('mercadopago_pix::app.shop.copy')
                    </button>
                @endif

                @if ($charge->ticket_url)
                    <a class="text-blue-700 underline" href="{{ $charge->ticket_url }}" target="_blank" rel="noopener">
                        @lang('mercadopago_pix::app.shop.ticket')
                    </a>
                @endif

                @if ($charge->expires_at)
                    <p class="text-sm text-zinc-500">
                        @lang('mercadopago_pix::app.shop.expires', ['date' => $charge->expires_at->timezone(config('app.timezone'))->format('d/m/Y H:i')])
                    </p>
                @endif

                <p class="text-sm text-zinc-500" role="status">@lang('mercadopago_pix::app.shop.waiting')</p>

                <form method="POST" action="{{ route('mercadopago.abandon', $charge->view_token) }}">
                    @csrf

                    <button type="submit" class="text-sm text-zinc-500 underline">
                        @lang('mercadopago_pix::app.shop.abandon')
                    </button>
                </form>
            @endif

            <div class="flex flex-wrap justify-center gap-4">
                @if (auth()->guard('customer')->id() === $order->customer_id && $order->customer_id)
                    <a class="secondary-button" href="{{ route('shop.customers.account.orders.view', $order->id) }}">
                        @lang('mercadopago_pix::app.shop.view-order')
                    </a>
                @endif

                <a class="secondary-button" href="{{ route('shop.home.index') }}">
                    @lang('mercadopago_pix::app.shop.continue')
                </a>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (() => {
                const root = document.getElementById('mercadopago-pix');

                if (! root) {
                    return;
                }

                root.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-pix-copy]');

                    if (! button) {
                        return;
                    }

                    navigator.clipboard.writeText(root.querySelector('[data-pix-code]').value).then(() => {
                        button.textContent = button.dataset.copied;
                    });
                });

                if (root.dataset.state !== 'pending') {
                    return;
                }

                const check = () => fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' } })
                    .then((response) => response.ok ? response.json() : { state: 'pending' })
                    .then(({ state }) => state === 'pending' ? setTimeout(check, 5000) : window.location.reload())
                    .catch(() => setTimeout(check, 10000));

                setTimeout(check, 5000);
            })();
        </script>
    @endpush
</x-shop::layouts>
