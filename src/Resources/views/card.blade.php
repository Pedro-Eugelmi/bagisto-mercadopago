<x-shop::layouts
    :has-header="true"
    :has-feature="false"
    :has-footer="true"
>
    <x-slot:title>
        @lang('mercadopago_pix::app.shop.card-title')
    </x-slot>

    <div
        class="container mt-8 px-15 max-lg:px-8"
        id="mercadopago-card"
        data-state="{{ $state }}"
        data-status-url="{{ route('mercadopago.status', $charge->view_token) }}"
        data-pay-url="{{ route('mercadopago.card', $charge->view_token) }}"
        data-csrf="{{ csrf_token() }}"
        v-pre
    >
        <div class="mx-auto grid max-w-xl justify-items-center gap-5 rounded-2xl border border-zinc-200 p-8 text-center max-md:p-5">
            <h1 class="text-2xl font-medium">@lang('mercadopago_pix::app.shop.card-title')</h1>

            <p class="text-zinc-500">
                @lang('mercadopago_pix::app.shop.order', ['id' => $order->increment_id])
                &middot;
                @lang('mercadopago_pix::app.shop.amount'): {{ core()->formatBasePrice($charge->amount) }}
            </p>

            @if ($state === 'paid')
                <p class="text-xl font-medium text-green-700">@lang('mercadopago_pix::app.shop.paid')</p>
            @elseif ($state === 'closed')
                <p class="text-xl font-medium text-red-700">@lang('mercadopago_pix::app.shop.closed')</p>
            @elseif ($state === 'pending')
                <p role="status">@lang('mercadopago_pix::app.shop.card-pending')</p>
            @else
                <p class="hidden w-full rounded-lg bg-red-50 p-3 text-red-700" role="alert" data-card-message></p>

                <div class="w-full" id="mercadopago-card-form">
                    <p class="text-sm text-zinc-500">@lang('mercadopago_pix::app.shop.card-loading')</p>
                </div>

                <p class="text-xs text-zinc-500">@lang('mercadopago_pix::app.shop.card-secure')</p>

                <form method="POST" action="{{ route('mercadopago.abandon', $charge->view_token) }}">
                    @csrf

                    <button type="submit" class="text-sm text-zinc-500 underline">
                        @lang('mercadopago_pix::app.shop.abandon')
                    </button>
                </form>
            @endif

            <a class="secondary-button" href="{{ route('shop.home.index') }}">
                @lang('mercadopago_pix::app.shop.continue')
            </a>
        </div>
    </div>

    @push('scripts')
        @if ($state === 'awaiting_card')
            <script src="https://sdk.mercadopago.com/js/v2"></script>
        @endif

        <script>
            (() => {
                const root = document.getElementById('mercadopago-card');

                if (! root) {
                    return;
                }

                if (root.dataset.state === 'pending') {
                    const check = () => fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' } })
                        .then((response) => response.ok ? response.json() : { state: 'pending' })
                        .then(({ state }) => state === 'pending' ? setTimeout(check, 5000) : window.location.reload())
                        .catch(() => setTimeout(check, 10000));

                    setTimeout(check, 5000);

                    return;
                }

                if (root.dataset.state !== 'awaiting_card' || typeof MercadoPago === 'undefined') {
                    return;
                }

                const message = root.querySelector('[data-card-message]');

                const showMessage = (text) => {
                    message.textContent = text;
                    message.classList.remove('hidden');
                };

                const mercadoPago = new MercadoPago(@json($publicKey), { locale: 'pt-BR' });

                mercadoPago.bricks().create('cardPayment', 'mercadopago-card-form', {
                    initialization: {
                        amount: {{ number_format((float) $charge->amount, 2, '.', '') }},
                        payer: { email: @json($order->customer_email) },
                    },
                    customization: {
                        paymentMethods: {
                            maxInstallments: {{ $maxInstallments }},
                            types: { excluded: @json($acceptsDebit ? [] : ['debit_card']) },
                        },
                    },
                    callbacks: {
                        onReady: () => {},
                        onError: () => showMessage(@json(trans('mercadopago_pix::app.shop.card-error'))),
                        onSubmit: (formData, additionalData) => fetch(root.dataset.payUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': root.dataset.csrf,
                            },
                            body: JSON.stringify({
                                token: formData.token,
                                payment_method_id: formData.payment_method_id,
                                payment_type: additionalData?.paymentTypeId ?? 'credit_card',
                                installments: formData.installments,
                                identification_type: formData.payer?.identification?.type,
                                identification_number: (formData.payer?.identification?.number ?? '').replace(/\D/g, ''),
                                last_four: additionalData?.lastFourDigits ?? null,
                            }),
                        })
                            .then((response) => response.json())
                            .then((result) => {
                                if (result.redirect_url) {
                                    window.location.href = result.redirect_url;

                                    return;
                                }

                                if (result.state === 'pending') {
                                    window.location.reload();

                                    return;
                                }

                                showMessage(result.message ?? @json(trans('mercadopago_pix::app.shop.card-error')));

                                throw new Error(result.state);
                            }),
                    },
                });
            })();
        </script>
    @endpush
</x-shop::layouts>
