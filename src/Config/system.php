<?php

$field = fn (string $name, string $type, array $extra = []) => array_merge([
    'name' => $name,
    'title' => 'mercadopago_pix::app.admin.'.str_replace('_', '-', $name),
    'type' => $type,
    'channel_based' => true,
    'locale_based' => false,
], $extra);

$status = fn () => [
    'name' => 'active',
    'title' => 'admin::app.configuration.index.sales.payment-methods.status',
    'type' => 'boolean',
    'channel_based' => true,
    'locale_based' => false,
];

$text = fn (string $name, string $type) => [
    'name' => $name,
    'title' => 'admin::app.configuration.index.sales.payment-methods.'.$name,
    'type' => $type,
    'depends' => 'active:1',
    'validation' => $name === 'title' ? 'required_if:active,1' : '',
    'channel_based' => true,
    'locale_based' => true,
];

$sort = fn () => [
    'name' => 'sort',
    'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
    'type' => 'number',
    'depends' => 'active:1',
    'validation' => 'required_if:active,1|integer|min:1',
    'channel_based' => true,
    'locale_based' => false,
];

return [
    [
        'key' => 'sales.payment_methods.mercadopago',
        'name' => 'mercadopago_pix::app.admin.credentials-name',
        'info' => 'mercadopago_pix::app.admin.credentials-info',
        'sort' => 2,
        'fields' => [
            $field('sandbox', 'boolean', ['info' => 'mercadopago_pix::app.admin.sandbox-info']),
            $field('public_key', 'text', ['info' => 'mercadopago_pix::app.admin.production-info']),
            $field('access_token', 'password', ['info' => 'mercadopago_pix::app.admin.production-info']),
            $field('test_public_key', 'text', ['info' => 'mercadopago_pix::app.admin.test-info']),
            $field('test_access_token', 'password', ['info' => 'mercadopago_pix::app.admin.test-info']),
            $field('webhook_secret', 'password', ['info' => 'mercadopago_pix::app.admin.webhook-secret-info']),
        ],
    ], [
        'key' => 'sales.payment_methods.mercadopago_pix',
        'name' => 'mercadopago_pix::app.admin.pix-name',
        'info' => 'mercadopago_pix::app.admin.pix-info',
        'sort' => 3,
        'fields' => [
            $status(),
            $text('title', 'text'),
            $text('description', 'textarea'),
            $field('expiration_minutes', 'select', [
                'depends' => 'active:1',
                'options' => array_map(fn ($minutes) => [
                    'title' => 'mercadopago_pix::app.admin.expiration-options.'.$minutes,
                    'value' => $minutes,
                ], [30, 60, 720, 1440, 2880, 4320, 7200, 10080]),
            ]),
            $sort(),
        ],
    ], [
        'key' => 'sales.payment_methods.mercadopago_card',
        'name' => 'mercadopago_pix::app.admin.card-name',
        'info' => 'mercadopago_pix::app.admin.card-info',
        'sort' => 4,
        'fields' => [
            $status(),
            $text('title', 'text'),
            $text('description', 'textarea'),
            $field('max_installments', 'select', [
                'depends' => 'active:1',
                'options' => array_map(fn ($count) => [
                    'title' => 'mercadopago_pix::app.admin.installment-options.'.$count,
                    'value' => $count,
                ], range(1, 12)),
            ]),
            $field('accept_debit', 'boolean', ['depends' => 'active:1']),
            $sort(),
        ],
    ],
];
