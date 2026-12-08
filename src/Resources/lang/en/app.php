<?php

return [
    'admin' => [
        'name' => 'Pix (Mercado Pago)',
        'info' => 'Take Pix payments through Mercado Pago. An order is marked paid only after the store confirms the payment with Mercado Pago. Webhook address: https://YOUR-STORE/mercadopago-pix/webhook, event "Order".',
        'access-token' => 'Production access token',
        'access-token-info' => 'The production credentials of your Mercado Pago application. It stays on the server.',
        'sandbox' => 'Test mode',
        'sandbox-info' => 'Uses the test access token. No real money moves.',
        'test-access-token' => 'Test access token',
        'test-access-token-info' => 'The test credentials of your Mercado Pago application.',
        'webhook-secret' => 'Webhook secret signature',
        'webhook-secret-info' => 'Under Webhooks in your Mercado Pago application. With it, forged notices are refused.',
        'expiration' => 'Pix code lifetime (minutes)',
        'expiration-info' => 'Between 30 minutes and 30 days (43200). After that, the unpaid order is canceled.',
    ],

    'shop' => [
        'title' => 'Pay with Pix',
        'order' => 'Order #:id',
        'amount' => 'Amount',
        'expires' => 'Pay by :date',
        'scan' => 'Open your bank app, choose Pix and scan the QR code.',
        'copy-paste' => 'Or use the Pix copy-and-paste code:',
        'copy' => 'Copy code',
        'copied' => 'Copied!',
        'ticket' => 'See the instructions on Mercado Pago',
        'waiting' => 'Waiting for the payment. This page updates by itself.',
        'paid' => 'Payment confirmed! Thank you for your purchase.',
        'closed' => 'This Pix code can no longer be paid. Place a new order if you still want the products.',
        'view-order' => 'View order',
        'continue' => 'Continue shopping',
        'cart-not-found' => 'Your cart was not found.',
        'unavailable' => 'Pix is not available for this order. Choose another payment method.',
        'charge-failed' => 'The Pix code could not be created. Your cart was kept; please try again.',
    ],

    'comments' => [
        'paid' => 'Pix confirmed by Mercado Pago (order :id). Invoice created.',
        'paid-not-invoiced' => 'Mercado Pago confirmed the Pix, but the order can no longer be invoiced (probably canceled already). Refund the customer or reopen the order.',
        'closed' => 'The Pix code was not paid (:status). Order canceled.',
        'refunded' => 'Mercado Pago reports the Pix for order :id was refunded. Record the refund on the order.',
        'charged-back' => 'Mercado Pago reports a dispute on the payment for order :id.',
    ],
];
