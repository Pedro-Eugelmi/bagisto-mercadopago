<?php

$field = fn (string $name, string $type, array $extra = []) => array_merge([
    'name' => $name,
    'title' => 'mercadopago_pix::app.admin.'.str_replace('_', '-', $name),
    'type' => $type,
    'depends' => 'active:1',
    'channel_based' => true,
    'locale_based' => false,
], $extra);

$text = fn (string $name, string $type, string $method, string $default) => $field($name, $type, [
    'depends' => $method.'_active:1',
    'default' => $default,
    'locale_based' => true,
]);

return [
    [
        'key' => 'sales.payment_methods.mercadopago',
        'name' => 'mercadopago_pix::app.admin.name',
        'info' => 'mercadopago_pix::app.admin.info',
        'sort' => 2,
        'fields' => [
            $field('active', 'boolean', [
                'title' => 'admin::app.configuration.index.sales.payment-methods.status',
                'depends' => null,
                'default' => '0',
            ]),
            $field('sandbox', 'blade', ['path' => 'mercadopago_pix::admin.credentials', 'default' => '1']),
            $field('public_key', 'blade', ['path' => 'mercadopago_pix::admin.drawn-above']),
            $field('access_token', 'blade', ['path' => 'mercadopago_pix::admin.drawn-above']),
            $field('test_public_key', 'blade', ['path' => 'mercadopago_pix::admin.drawn-above']),
            $field('test_access_token', 'blade', ['path' => 'mercadopago_pix::admin.drawn-above']),
            $field('webhook_secret', 'blade', ['path' => 'mercadopago_pix::admin.drawn-above']),
            $field('pix_active', 'boolean', ['info' => 'mercadopago_pix::app.admin.pix-info', 'default' => '0']),
            $text('pix_title', 'text', 'pix', 'Pix'),
            $text('pix_description', 'textarea', 'pix', 'Pague com Pix pelo app do seu banco.'),
            $field('pix_expiration_minutes', 'select', [
                'depends' => 'pix_active:1',
                'default' => '60',
                'options' => array_map(fn ($minutes) => [
                    'title' => 'mercadopago_pix::app.admin.expiration-options.'.$minutes,
                    'value' => $minutes,
                ], [30, 60, 720, 1440, 2880, 4320, 7200, 10080]),
            ]),
            $field('card_active', 'boolean', ['info' => 'mercadopago_pix::app.admin.card-info', 'default' => '0']),
            $text('card_title', 'text', 'card', 'Cartão de crédito ou débito'),
            $text('card_description', 'textarea', 'card', 'Pague com cartão pelo Mercado Pago.'),
            $field('card_max_installments', 'select', [
                'depends' => 'card_active:1',
                'default' => '1',
                'options' => array_map(fn ($count) => [
                    'title' => 'mercadopago_pix::app.admin.installment-options.'.$count,
                    'value' => $count,
                ], range(1, 12)),
            ]),
            $field('card_accept_debit', 'boolean', ['depends' => 'card_active:1', 'default' => '1']),
            $field('sort', 'number', [
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'validation' => 'required_if:active,1|integer|min:1',
                'default' => '2',
            ]),
        ],
    ],
];
