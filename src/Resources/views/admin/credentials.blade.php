@php
    $settings = app(\BagistoMercadoPagoPix\Support\Settings::class);

    $channel = core()->getRequestedChannelCode();

    $sandbox = $settings->isSandbox($channel);

    $name = fn (string $setting) => $field->getNameField(\BagistoMercadoPagoPix\Support\Settings::KEY.'.'.$setting);

    $ending = fn (?string $secret) => filled($secret) ? mb_substr($secret, -4) : null;

    $modes = [
        'test' => [
            'value' => '1',
            'public_key' => 'test_public_key',
            'access_token' => 'test_access_token',
        ],
        'live' => [
            'value' => '0',
            'public_key' => 'public_key',
            'access_token' => 'access_token',
        ],
    ];

    $inputClass = 'w-full rounded-md border px-3 py-2.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-gray-400 dark:focus:border-gray-400';

    $labelClass = 'mb-1.5 flex items-center gap-1 text-xs font-medium text-gray-800 dark:text-white';
@endphp

<div
    class="mp-creds"
    data-mp-creds
    data-test-url="{{ route('admin.mercadopago.credentials.test') }}"
    data-channel="{{ $channel }}"
    v-pre
>
    <div>
        <p class="{{ $labelClass }}">@lang('mercadopago_pix::app.admin.creds.mode')</p>

        <div class="mp-mode" role="radiogroup">
            @foreach (['test' => 'flask', 'live' => 'store'] as $mode => $icon)
                <label class="mp-mode__option mp-mode__option--{{ $mode }}">
                    <input
                        type="radio"
                        name="{{ $name('sandbox') }}"
                        value="{{ $modes[$mode]['value'] }}"
                        data-mp-mode="{{ $mode }}"
                        @checked($sandbox === ($mode === 'test'))
                    >

                    <span class="mp-mode__card">
                        <span class="mp-mode__icon" aria-hidden="true">
                            @if ($icon === 'flask')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 3v6.5L4.6 18.4A1.7 1.7 0 0 0 6.1 21h11.8a1.7 1.7 0 0 0 1.5-2.6L14 9.5V3"/><path d="M7.5 15h9"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9h18v1.5a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M5 13v8h14v-8"/><path d="M10 21v-5h4v5"/></svg>
                            @endif
                        </span>

                        <span class="mp-mode__text">
                            <span class="mp-mode__title">@lang('mercadopago_pix::app.admin.creds.mode-'.$mode)</span>
                            <span class="mp-mode__hint">@lang('mercadopago_pix::app.admin.creds.mode-'.$mode.'-hint')</span>
                        </span>

                        <span class="mp-mode__check" aria-hidden="true"></span>
                    </span>
                </label>
            @endforeach
        </div>
    </div>

    @foreach ($modes as $mode => $keys)
        @php
            $savedToken = $ending($settings->get($keys['access_token'], $channel));
        @endphp

        <div class="mp-keys mp-keys--{{ $mode }}" data-mp-keys="{{ $mode }}">
            <div class="mp-grid">
                <div>
                    <label class="{{ $labelClass }}" for="mp-{{ $mode }}-public-key">
                        @lang('mercadopago_pix::app.admin.creds.public-key')
                    </label>

                    <input
                        type="text"
                        id="mp-{{ $mode }}-public-key"
                        class="{{ $inputClass }}"
                        name="{{ $name($keys['public_key']) }}"
                        value="{{ $settings->get($keys['public_key'], $channel) }}"
                        placeholder="{{ $mode === 'test' ? 'TEST-…' : 'APP_USR-…' }}"
                        autocomplete="off"
                        spellcheck="false"
                        data-mp-public-key
                    >
                </div>

                <div>
                    <label class="{{ $labelClass }}" for="mp-{{ $mode }}-access-token">
                        @lang('mercadopago_pix::app.admin.creds.access-token')
                    </label>

                    <input
                        type="password"
                        id="mp-{{ $mode }}-access-token"
                        class="{{ $inputClass }}"
                        data-name="{{ $name($keys['access_token']) }}"
                        placeholder="{{ $savedToken ? trans('mercadopago_pix::app.admin.creds.saved', ['end' => $savedToken]) : trans('mercadopago_pix::app.admin.creds.paste-token') }}"
                        autocomplete="new-password"
                        spellcheck="false"
                        data-mp-secret
                        data-mp-access-token
                    >
                </div>
            </div>
        </div>
    @endforeach

    <div class="mp-webhook">
        @php
            $savedSecret = $ending($settings->get('webhook_secret', $channel));
        @endphp

        <label class="{{ $labelClass }}" for="mp-webhook-secret">
            @lang('mercadopago_pix::app.admin.creds.webhook-secret')
        </label>

        <input
            type="password"
            id="mp-webhook-secret"
            class="{{ $inputClass }}"
            data-name="{{ $name('webhook_secret') }}"
            placeholder="{{ $savedSecret ? trans('mercadopago_pix::app.admin.creds.saved', ['end' => $savedSecret]) : trans('mercadopago_pix::app.admin.creds.paste-secret') }}"
            autocomplete="new-password"
            spellcheck="false"
            data-mp-secret
        >

        <p class="mp-hint">@lang('mercadopago_pix::app.admin.creds.webhook-hint', ['url' => route('mercadopago.webhook')])</p>
    </div>

    <div class="mp-test">
        <button type="button" class="secondary-button" data-mp-test>
            @lang('mercadopago_pix::app.admin.creds.test-button')
        </button>

        <a
            class="mp-where"
            href="https://www.mercadopago.com.br/developers/panel/app"
            target="_blank"
            rel="noopener noreferrer"
        >
            @lang('mercadopago_pix::app.admin.creds.where')
        </a>
    </div>

    <ul
        class="mp-result"
        data-mp-result
        aria-live="polite"
        data-testing="{{ trans('mercadopago_pix::app.admin.creds.testing') }}"
        data-failed="{{ trans('mercadopago_pix::app.admin.creds.request-failed') }}"
    ></ul>
</div>

@pushOnce('styles')
    <style>
        .mp-creds {
            display: grid;
            gap: 16px;
            margin-bottom: 16px;
        }

        form:has(input[type="checkbox"][name="sales[payment_methods][mercadopago][active]"]:not(:checked)) .mp-creds {
            display: none;
        }

        .mp-mode {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .mp-mode__option {
            position: relative;
            cursor: pointer;
        }

        .mp-mode__option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .mp-mode__card {
            display: flex;
            align-items: center;
            gap: 12px;
            height: 100%;
            padding: 14px 16px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            transition: border-color .15s, box-shadow .15s, background-color .15s;
        }

        .mp-mode__option:hover .mp-mode__card {
            border-color: #9ca3af;
        }

        .mp-mode__option input:focus-visible + .mp-mode__card {
            outline: 2px solid var(--color-blue-600, #2563eb);
            outline-offset: 2px;
        }

        .mp-mode__option input:checked + .mp-mode__card {
            border-color: var(--color-blue-600, #2563eb);
            box-shadow: 0 0 0 1px var(--color-blue-600, #2563eb);
            background: color-mix(in srgb, var(--color-blue-600, #2563eb) 6%, transparent);
        }

        .mp-mode__icon {
            display: grid;
            flex: none;
            place-items: center;
            width: 40px;
            height: 40px;
            border-radius: 999px;
        }

        .mp-mode__icon svg {
            width: 20px;
            height: 20px;
        }

        .mp-mode__option--test .mp-mode__icon {
            background: #fef3c7;
            color: #b45309;
        }

        .mp-mode__option--live .mp-mode__icon {
            background: #dcfce7;
            color: #15803d;
        }

        .mp-mode__text {
            display: grid;
            flex: 1;
            gap: 2px;
        }

        .mp-mode__title {
            font-size: 14px;
            font-weight: 600;
            color: #1f2937;
        }

        .mp-mode__hint,
        .mp-hint {
            font-size: 12px;
            line-height: 1.4;
            color: #6b7280;
        }

        .mp-mode__check {
            flex: none;
            width: 18px;
            height: 18px;
            border: 2px solid #d1d5db;
            border-radius: 999px;
            transition: border-color .15s, border-width .15s;
        }

        .mp-mode__option input:checked + .mp-mode__card .mp-mode__check {
            border-color: var(--color-blue-600, #2563eb);
            border-width: 5px;
        }

        .mp-creds:has([data-mp-mode="test"]:checked) .mp-keys--live,
        .mp-creds:has([data-mp-mode="live"]:checked) .mp-keys--test {
            display: none;
        }

        .mp-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 16px;
        }

        .mp-hint {
            margin-top: 6px;
            word-break: break-all;
        }

        .mp-test {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 16px;
        }

        .mp-where {
            font-size: 13px;
            font-weight: 600;
            color: var(--color-blue-600, #2563eb);
        }

        .mp-where:hover {
            text-decoration: underline;
        }

        .mp-result {
            display: grid;
            gap: 6px;
        }

        .mp-result:empty {
            display: none;
        }

        .mp-result li {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.4;
        }

        .mp-result li::before {
            flex: none;
            font-weight: 700;
        }

        .mp-result .mp-result--ok {
            background: #f0fdf4;
            color: #166534;
        }

        .mp-result .mp-result--ok::before {
            content: "✓";
        }

        .mp-result .mp-result--warning {
            background: #fffbeb;
            color: #92400e;
        }

        .mp-result .mp-result--warning::before {
            content: "!";
        }

        .mp-result .mp-result--error {
            background: #fef2f2;
            color: #991b1b;
        }

        .mp-result .mp-result--error::before {
            content: "✕";
        }

        .mp-result .mp-result--info {
            background: #f3f4f6;
            color: #374151;
        }

        .dark .mp-mode__card {
            border-color: #1f2937;
        }

        .dark .mp-mode__title {
            color: #fff;
        }

        .dark .mp-mode__hint,
        .dark .mp-hint {
            color: #9ca3af;
        }

        .dark .mp-result li {
            background: #111827;
        }

        @media (max-width: 640px) {
            .mp-mode,
            .mp-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }
    </style>
@endPushOnce

@pushOnce('scripts')
    <script>
        (() => {
            document.addEventListener('input', (event) => {
                const input = event.target.closest?.('[data-mp-secret]');

                if (! input) {
                    return;
                }

                if (input.value.trim() === '') {
                    input.removeAttribute('name');
                } else {
                    input.setAttribute('name', input.dataset.name);
                }
            });

            const show = (list, items) => {
                list.replaceChildren(...items.map(({ status, message }) => {
                    const item = document.createElement('li');

                    item.className = 'mp-result--' + status;

                    item.textContent = message;

                    return item;
                }));
            };

            document.addEventListener('click', async (event) => {
                const button = event.target.closest?.('[data-mp-test]');

                if (! button) {
                    return;
                }

                const root = button.closest('[data-mp-creds]');

                const mode = root.querySelector('[data-mp-mode]:checked')?.dataset.mpMode ?? 'test';

                const keys = root.querySelector('[data-mp-keys="' + mode + '"]');

                const list = root.querySelector('[data-mp-result]');

                const token = root.closest('form')?.querySelector('input[name="_token"]')?.value ?? '';

                button.disabled = true;

                show(list, [{ status: 'info', message: list.dataset.testing }]);

                try {
                    const response = await fetch(root.dataset.testUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            mode,
                            channel: root.dataset.channel,
                            public_key: keys.querySelector('[data-mp-public-key]').value,
                            access_token: keys.querySelector('[data-mp-access-token]').value,
                        }),
                    });

                    const result = await response.json();

                    show(list, response.ok ? result.checks : [{ status: 'error', message: result.message || list.dataset.failed }]);
                } catch {
                    show(list, [{ status: 'error', message: list.dataset.failed }]);
                } finally {
                    button.disabled = false;
                }
            });
        })();
    </script>
@endPushOnce
