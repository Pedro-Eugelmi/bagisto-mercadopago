<?php

use BagistoMercadoPagoPix\Payment\MercadoPagoCard;
use BagistoMercadoPagoPix\Payment\MercadoPagoPix;

return [
    'mercadopago_pix' => [
        'class' => MercadoPagoPix::class,
        'code' => 'mercadopago_pix',
        'title' => 'Pix',
        'description' => 'Pague com Pix pelo app do seu banco.',
        'active' => false,
        'expiration_minutes' => 60,
        'sort' => 2,
    ],

    'mercadopago_card' => [
        'class' => MercadoPagoCard::class,
        'code' => 'mercadopago_card',
        'title' => 'Cartão de crédito ou débito',
        'description' => 'Pague com cartão pelo Mercado Pago.',
        'active' => false,
        'max_installments' => 1,
        'accept_debit' => true,
        'sort' => 3,
    ],

    'mercadopago' => [
        'sandbox' => true,
    ],
];
