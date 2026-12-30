# Sprint 56B: Nine ways to pay an invoice online, Stripe first

- **Goal:** clients pay invoices and quotes with the provider their business uses, and the owner can test card payments with Stripe straight away.
- **Status:** Done. Stripe is tested end to end against Stripe's documented responses; the other eight are built and tested the same way and need a first try with real test keys.
- **Decision:** [ADR-0159](../adr/0159-payment-providers-behind-one-dispatcher.md).

## Leader review

| Leader                   | What they do                              | What we built                                                                                  |
| ------------------------ | ----------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Xero                     | Pay now button with Stripe on the invoice | A pay button per connected provider on the client's invoice page                               |
| Zoho Invoice             | Many gateways, chosen per organisation    | Each company connects its own providers under Settings → Integrations, with steps and a Test   |
| Sage Business Cloud (ZA) | Local gateways and instant EFT            | Yoco, Ozow, Peach Payments, iKhokha, Netcash, PayFast and Paystack alongside Stripe and PayPal |

## Built

- **Providers:** Stripe, PayPal, Yoco, Ozow, Peach Payments, iKhokha, Netcash, Paystack and PayFast, each a gateway behind one dispatcher.
- **The client's invoice page** shows a button for each connected provider that takes the invoice's currency, in plain words ("Pay with card (Stripe)", "Pay with instant EFT (Ozow)").
- **Recorded only when the provider confirms,** by reading the payment back or from its signed notification; exact amounts only; a repeated confirmation records one payment.
- **Netcash** says plainly it isn't ready until the platform's vendor key is set.

## Testing Stripe on the test server

1. Create a free Stripe account and stay in **Test mode** (toggle at the top of the Stripe dashboard).
2. Developers → API keys: copy the **Secret key** (`sk_test_…`).
3. Developers → Webhooks → Add endpoint: `https://<company address>/api/v1/billing/webhooks/stripe`, event `checkout.session.completed`; copy the **Signing secret** (`whsec_…`). Optional: without it, payments are still confirmed when the client returns.
4. In the hub, as the company owner: Settings → Integrations → Stripe, paste both, press **Test**, then Save.
5. Issue an invoice, open its client link, press **Pay with card (Stripe)**, pay with card `4242 4242 4242 4242`, any future date, any CVC. The invoice shows paid and the payment is in the books.
6. Card `4000 0000 0000 0002` is declined: nothing is recorded.

## Tests

- Stripe Checkout for exactly what's owed, with an idempotency key; nothing recorded while Stripe says unpaid or for a different amount; one payment however often the client returns.
- Stripe webhook: wrong secret and replayed (older than five minutes) refused; Stripe's retries record one payment.
- Only providers that take the invoice's currency are offered (PayPal not offered for rand).
- Signature checks for Stripe, Yoco (Standard Webhooks), Netcash and Ozow.
- The client's page names every provider and sends the payer to the provider's page.
