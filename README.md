# Bagisto Mercado Pago Pix

An unofficial Mercado Pago payment module for Bagisto 2.5, built for Brazilian stores. It will start with Pix.

An order is marked as paid only after the store's server confirms the payment with Mercado Pago, never because the customer's browser says so.

> **Status: planning.** There is no working code yet. Do not use it with real payments.

## How it will work

1. The server takes the total from the cart, never from the browser.
2. The order is created as pending payment.
3. The server creates a Pix order with Mercado Pago's Orders API (`POST /v1/orders`), with the store's order number as `external_reference` and an idempotency key.
4. The customer sees the QR code and the copy-and-paste code.
5. Mercado Pago notifies the store through a webhook.
6. The server checks the notification signature, then reads the order from Mercado Pago (`GET /v1/orders/{id}`).
7. Only when it is `processed` / `accredited`, and the reference, amount and currency match, is the order invoiced.

## Safety rules

- Return pages only display information; opening one never changes an order.
- A repeated notification never invoices an order twice.
- The access token and the webhook secret stay on the server and are never logged.
- A scheduled task checks pending orders, in case a notification is lost.

## Milestones

- [ ] Package skeleton and admin settings (keys, webhook secret, test mode, expiry), inactive by default
- [ ] Create the Pix order and show the QR code
- [ ] Webhook with signature check and server-side confirmation
- [ ] Expired, canceled and refunded payments, and the scheduled check
- [ ] Automated tests: approved, expired, repeated notification, forged notification, wrong amount
- [ ] Test with Mercado Pago test credentials on a public HTTPS address

Card and boleto may follow after Pix.

## To confirm before coding

- The exact format of the webhook signature, which the documentation pages we read do not spell out.
- The endpoint that cancels a pending order.

## References

- [Orders API overview](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/overview)
- [Pix integration](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/payment-integration/pix)
- [Notifications](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/notifications)
- [Testing Pix](https://www.mercadopago.com.br/developers/en/docs/checkout-api-orders/integration-test/pix)

## Security

Never put keys, `.env` files or customer data in an issue or a pull request.

This project is not affiliated with or endorsed by Mercado Pago, Bagisto or Webkul.
