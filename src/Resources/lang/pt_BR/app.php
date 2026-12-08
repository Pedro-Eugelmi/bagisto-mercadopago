<?php

return [
    'admin' => [
        'name' => 'Pix (Mercado Pago)',
        'info' => 'Receba por Pix pelo Mercado Pago. O pedido só é marcado como pago depois que a loja confirma o pagamento com o Mercado Pago. Endereço do webhook: https://SUA-LOJA/mercadopago-pix/webhook, evento "Order".',
        'access-token' => 'Access token de produção',
        'access-token-info' => 'Credenciais de produção da sua aplicação no Mercado Pago. Fica só no servidor.',
        'sandbox' => 'Modo de teste',
        'sandbox-info' => 'Usa o access token de teste. Nenhum dinheiro de verdade é movimentado.',
        'test-access-token' => 'Access token de teste',
        'test-access-token-info' => 'Credenciais de teste da sua aplicação no Mercado Pago.',
        'webhook-secret' => 'Assinatura secreta do webhook',
        'webhook-secret-info' => 'Em Webhooks na sua aplicação do Mercado Pago. Com ela, avisos falsos são recusados.',
        'expiration' => 'Validade do código Pix (minutos)',
        'expiration-info' => 'Entre 30 minutos e 30 dias (43200). Depois disso, o pedido não pago é cancelado.',
    ],

    'shop' => [
        'title' => 'Pague com Pix',
        'order' => 'Pedido #:id',
        'amount' => 'Valor',
        'expires' => 'Pague até :date',
        'scan' => 'Abra o app do seu banco, escolha Pix e leia o QR code.',
        'copy-paste' => 'Ou use o Pix copia e cola:',
        'copy' => 'Copiar código',
        'copied' => 'Copiado!',
        'ticket' => 'Ver instruções no Mercado Pago',
        'waiting' => 'Aguardando o pagamento. Esta página atualiza sozinha.',
        'paid' => 'Pagamento confirmado! Obrigado pela sua compra.',
        'closed' => 'Este código Pix não pode mais ser pago. Faça um novo pedido se ainda quiser os produtos.',
        'view-order' => 'Ver pedido',
        'continue' => 'Continuar comprando',
        'cart-not-found' => 'Seu carrinho não foi encontrado.',
        'unavailable' => 'O Pix não está disponível para este pedido. Escolha outra forma de pagamento.',
        'charge-failed' => 'Não foi possível gerar o código Pix. Seu carrinho foi mantido; tente novamente.',
    ],

    'comments' => [
        'paid' => 'Pix confirmado pelo Mercado Pago (pedido :id). Fatura criada.',
        'paid-not-invoiced' => 'O Mercado Pago confirmou o Pix, mas o pedido não pode mais ser faturado (provavelmente já cancelado). Reembolse o cliente ou reabra o pedido.',
        'closed' => 'O código Pix não foi pago (:status). Pedido cancelado.',
        'refunded' => 'O Mercado Pago informa que o Pix do pedido :id foi reembolsado. Registre o reembolso no pedido.',
        'charged-back' => 'O Mercado Pago informa uma contestação do pagamento do pedido :id.',
    ],
];
