<?php

use BagistoMercadoPagoPix\Payment\MercadoPagoPix;

return [
    'mercadopago_pix' => [
        'class' => MercadoPagoPix::class,
        'code' => 'mercadopago_pix',
        'title' => 'Pix',
        'description' => 'Pague com Pix pelo app do seu banco.',
        'active' => false,
        'sandbox' => true,
        'expiration_minutes' => 60,
        'sort' => 2,
    ],
];
