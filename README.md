# Bagisto Mercado Pago Pix

An unofficial Mercado Pago Pix payment module for Bagisto 2.5, built for Brazilian stores.

An order is marked as paid only after the store's server confirms the payment with Mercado Pago, never because the customer's browser says so.

> **Status:** Pix is implemented and covered by automated tests against a simulated Mercado Pago. It has **not yet been tested against Mercado Pago's real sandbox**. Do not use it with real payments yet.

## How it works

1. At checkout the customer chooses Pix and places the order.
2. The module creates the Bagisto order as **Pending Payment**, taking the total from the order on the server.
3. It creates a Pix order with Mercado Pago's Orders API (`POST /v1/orders`), with a unique reference and an idempotency key, so a retry never charges twice.
4. The customer sees the QR code and the copy-and-paste code. The page checks the status every few seconds.
5. When Mercado Pago sends a notice to the webhook, the module checks its signature, then reads the order from Mercado Pago (`GET /v1/orders/{id}`).
6. Only when Mercado Pago reports it `processed`, with the same reference, amount and currency, is the order invoiced and moved to **Processing**.

If the code expires or is canceled, the order is canceled and its stock returned. If a paid Pix is refunded or disputed, a note is added to the order for the merchant.

### Safety rules

- Return and payment pages only display information; opening one never changes an order.
- A notice is only a cue to ask Mercado Pago. Its content is never trusted, and a forged signature is refused.
- The same notice arriving many times invoices the order once.
- A payment for a different amount, reference or currency is not accepted.
- The access token and webhook secret stay on the server.
- A scheduled task (`mercadopago-pix:sync`, every five minutes) checks open charges, in case a notice is lost.

## Requirements

- Bagisto 2.5, PHP 8.4
- Store base currency **BRL**
- A Mercado Pago application with Checkout Transparente (Orders API)
- The Laravel scheduler running (`php artisan schedule:run` every minute)

## Installation

Not on Packagist yet. Add the repository to the store's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/Pedro-Eugelmi/bagisto-mercadopago-pix" }
]
```

Then:

```bash
composer require pedro-eugelmi/bagisto-mercadopago-pix:dev-main
php artisan migrate
php artisan optimize:clear
```

The service provider is discovered automatically. No Bagisto file needs to change.

## Setup

In the admin, open **Configuration → Sales → Payment Methods → Pix (Mercado Pago)**:

| Field | What goes there |
|---|---|
| Status | Off by default |
| Production access token | From your Mercado Pago application's production credentials |
| Test mode and test access token | For testing without real money |
| Webhook secret signature | From the Webhooks section of your Mercado Pago application |
| Pix code lifetime | Minutes, from 30 to 43200 (30 days). Default 60 |

In your Mercado Pago application, set the webhook URL to `https://YOUR-STORE/mercadopago-pix/webhook` and subscribe to the **Order** event.

To test in the sandbox, use a customer whose first name is `APRO`: Mercado Pago then approves the Pix automatically.

## Running the tests

The tests run inside a Bagisto 2.5 installation, using its database inside transactions that are rolled back. With this repository at `/pkg` and Bagisto at `/var/www/html`:

```bash
cd /pkg
php /var/www/html/vendor/bin/pest
```

Set `BAGISTO_PATH` if Bagisto lives elsewhere. Mercado Pago is simulated in memory; the tests make no real network calls.

They cover: creating the charge from the order total, an approved payment, the same notice sent three times, forged notices, a wrong amount, reference or currency, expired and canceled codes, refunds, a payment arriving after cancelation, Mercado Pago being unreachable, the payment page, and the scheduled check.

## Not done yet

- A test against Mercado Pago's real sandbox, which needs test credentials and a public HTTPS address.
- Refunds from the Bagisto admin. A refund made in Mercado Pago is noted on the order but must be recorded in Bagisto by hand.
- Card and boleto.
- Translations other than Portuguese (Brazil) and English.
- A license.

## References

- [Orders API overview](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/overview)
- [Pix integration](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/payment-integration/pix)
- [Notifications](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/notifications)
- [Testing Pix](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/integration-test/pix)
- The webhook signature check follows `WebhookSignatureValidator` in Mercado Pago's [official PHP SDK](https://github.com/mercadopago/sdk-php).

## Security

Never put keys, `.env` files or customer data in an issue or a pull request.

This project is not affiliated with or endorsed by Mercado Pago, Bagisto or Webkul.
