# Bagisto Mercado Pago: Pix and Cards

An unofficial Mercado Pago module for Bagisto 2.5, built for Brazilian stores: **Pix**, and **credit and debit cards**. The repository and package keep the name `bagisto-mercadopago-pix`, from when the module only did Pix.

An order is marked as paid only after the store's server confirms the payment with Mercado Pago, never because the customer's browser says so.

> **Status:** Pix and cards are implemented and covered by 121 automated tests against a simulated Mercado Pago. They have **not yet been tested against Mercado Pago's real sandbox**. Do not use them with real payments yet.

## How it works

Both methods use Mercado Pago's Orders API. The module creates the Bagisto order as **Pending Payment**, takes the total from that order on the server, and stores one Mercado Pago charge per order.

### Pix

1. The customer chooses Pix and places the order.
2. The module creates a Pix order at Mercado Pago (`POST /v1/orders`) with a unique reference and an idempotency key, so a retry never charges twice.
3. The customer sees the QR code and the copy-and-paste code, and gets them by e-mail too, with a link back to the payment page.
4. When Mercado Pago sends a notice, the module checks its signature and reads the order from Mercado Pago (`GET /v1/orders/{id}`).
5. Only when Mercado Pago reports it `processed`, with the same reference, amount and currency, is the order invoiced and moved to **Processing**.

If the code expires, the order is canceled and its stock returned.

### Cards

1. The customer chooses card and places the order, then types the card into Mercado Pago's own form (Card Payment Brick). The card number and security code go straight to Mercado Pago, which returns a one-time token; they never reach the store's server.
2. The store sends that token to Mercado Pago with the order total, the installments and the buyer's CPF or CNPJ.
3. An approved card invoices the order at once. A declined card leaves the order open, so the customer can try another card; each attempt uses a new reference and idempotency key. A card held for review waits for Mercado Pago's notice.
4. A card order nobody pays within an hour is canceled and its stock returned.

Installments go up to the limit the merchant sets (1 to 12); debit cards are always a single payment and can be turned off.

### Cancellations and refunds from the admin

- **Canceling an unpaid order** in the admin also cancels its Pix code or card charge at Mercado Pago, so it can no longer be paid. Before canceling, the module asks Mercado Pago whether it was paid in the meantime: a paid order is invoiced instead and the cancellation is stopped with a message. If Mercado Pago cannot be reached, the cancellation is refused rather than done blind.
- **Creating a refund** in the admin sends it to Mercado Pago: the whole payment for a full refund, or the amount for a partial one. If Mercado Pago does not accept it, Bagisto records nothing, so the store never shows a refund that did not happen. A refund larger than what is left is refused.
- The customer can give up on an unpaid order from the payment page; the order is canceled and the cart comes back.

### Safety rules

- Payment pages only display information; opening one never changes an order.
- A notice is only a cue to ask Mercado Pago. Its content is never trusted, and a forged signature is refused.
- The amount charged always comes from the order; anything the browser sends as an amount is ignored.
- The same notice arriving many times invoices the order once, and a paid order is never charged again.
- A payment for a different amount, reference or currency is not accepted.
- The access token and webhook secret stay on the server; only the public key reaches the browser, on the card page.
- A scheduled task (`mercadopago:sync`, every five minutes) checks open charges in case a notice is lost, and cancels abandoned card orders.

## Requirements

- Bagisto 2.5, PHP 8.4
- Store base currency **BRL**
- A Mercado Pago application with Checkout Transparente (Orders API)
- The Laravel scheduler running (`php artisan schedule:run` every minute)
- A queue worker, for the Pix e-mail

## Installation

Not on Packagist yet. Add the repository to the store's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/Pedro-Eugelmi/bagisto-mercadopago", "no-api": true }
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

In the admin, open **Configuration → Sales → Payment Methods → Mercado Pago (Pix and cards)**. Everything is in this one section:

| Field | What goes there |
|---|---|
| Status | Switches Mercado Pago on; off by default |
| Mode | Two cards: **Test** (fake payments, test credentials) or **Live** (real money). Only the chosen mode's keys are shown |
| Public key and access token | Side by side, for the chosen mode. A saved access token is never shown on the page; leave the field empty to keep it |
| Webhook secret signature | From the Webhooks section of your Mercado Pago application; kept hidden like the access token |
| Accept Pix | Then the name and description shown at checkout, and the code lifetime (30 minutes to 7 days, default 1 hour) |
| Accept credit and debit cards | Then the name and description shown at checkout, the maximum installments (default single payment) and whether debit cards are taken. Cards also need the public key |
| Sort order | Mercado Pago's place at checkout; Pix is listed first, cards right after |

**Test credentials** asks Mercado Pago which account the access token opens, without saving anything: it says whether the token is valid, refuses an account outside Brazil and warns when a test account is used in Live mode. Empty fields are tested with the saved keys. The public key's format is checked only, because Mercado Pago confirms it on the first card payment.

At checkout Pix and cards still appear as two separate options.

In your Mercado Pago application, set the webhook URL to `https://YOUR-STORE/mercadopago/webhook` and subscribe to the **Order** event.

To test in the sandbox, use a buyer whose first name is `APRO` for Pix, and Mercado Pago's test cards for cards.

## Running the tests

The tests run inside a Bagisto 2.5 installation, using its database inside transactions that are rolled back. With this repository at `/pkg` and Bagisto at `/var/www/html`:

```bash
cd /pkg
php /var/www/html/vendor/bin/pest
```

Set `BAGISTO_PATH` if Bagisto lives elsewhere. Mercado Pago is simulated in memory; the tests make no real network calls.

They cover, among others:

- Pix: creating the charge from the order total, an approved payment, the same notice sent three times, forged notices, a wrong amount, reference or currency, expired codes, a payment arriving after cancellation, Mercado Pago being unreachable, the e-mail, the scheduled check.
- Cards: approved, declined then retried with new keys, rejected, Mercado Pago failing, held for review then approved, an amount sent by the browser being ignored, raw card data never forwarded, installments and card types outside the settings refused without calling Mercado Pago, a paid order never charged twice, abandoned orders canceled, the access token never on the page.
- Admin: the credentials test (valid, refused and unreachable tokens, saved keys of each mode, accounts outside Brazil, test accounts in Live mode, public key format, only for admins allowed to change the configuration), saved secrets never on the page and kept when saved empty; canceling cancels at Mercado Pago, a paid order is invoiced instead of canceled, cancellation refused when Mercado Pago is unreachable, full and partial refunds, a refund Mercado Pago refuses leaves no refund in the store, a refund larger than the payment refused.

Not tested yet: Mercado Pago's real sandbox, the card form in a real browser (its JavaScript has never run), real e-mail delivery. No outside security review has been done.

## Known risks

The way an order is marked paid has no known weakness: a forged notice, an amount changed in the browser or a repeated request does not mark an order paid. These risks remain:

- **Test mode left on in a live store.** Anyone can pay with Mercado Pago's public test cards, and the store would invoice the order. Nothing blocks this yet. Never leave test mode on in a live store.
- **Stolen cards.** As in any card store, an approved stolen card can be disputed later and the store loses the money and the goods; the module only adds a note to the order. The module does not yet send Mercado Pago's device fingerprint, which its fraud check uses, and does not limit the card attempts on one order (only 10 attempts a minute per address), so the card page could be used to test stolen cards.
- **A leaked access token.** Bagisto saves it in the database as plain text. Protect the database and its backups, give staff restricted roles, and generate a new token in Mercado Pago if it leaks.
- **Staff refunds.** Anyone with refund permission can send money back. It always goes to the original payer, never to the staff member, but grant the permission only to people you trust.
- **A Pix paid just after its order was canceled.** The money arrives on a canceled order; a note is added and the merchant refunds or ships it by hand.

## Not done yet

- Blocking test mode in a live store, a limit on card attempts per order, and Mercado Pago's device fingerprint.
- A test against Mercado Pago's real sandbox, which needs test credentials and a public HTTPS address.
- Who pays installment interest depends on the Mercado Pago account's settings; check it in the sandbox before offering installments.
- 3-D Secure challenges: a card that asks for one is treated as under review, and the order waits for Mercado Pago's notice.
- Decline reasons are shown as a generic message; the specific reason is saved on the order for the merchant.
- A refund made in the Mercado Pago dashboard is noted on the order but must be recorded in Bagisto by hand.
- Boleto.
- Translations other than Portuguese (Brazil) and English.
- A license.

## References

- [Orders API overview](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/overview)
- [Pix integration](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/payment-integration/pix)
- [Card integration](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/payment-integration/cards)
- [Notifications](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/notifications)
- The webhook signature check follows `WebhookSignatureValidator` in Mercado Pago's [official PHP SDK](https://github.com/mercadopago/sdk-php).
- The feature set (cancel and refund from the store, Pix by e-mail, card brick) follows Mercado Pago's WooCommerce plugin; no code was taken from it.

## Security

Never put keys, `.env` files or customer data in an issue or a pull request.

This project is not affiliated with or endorsed by Mercado Pago, Bagisto or Webkul.
