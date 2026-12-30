# ADR-0159: Payment providers behind one dispatcher

- Status: Accepted
- Date: 2026-12-30
- Sprint: 56B

## Context

Invoices and quotes could be paid online only through Paystack and PayFast. South African businesses also use Yoco, Ozow (instant EFT), Peach Payments, iKhokha and Netcash, and international clients pay with Stripe or PayPal. The owner wants to test card payments with Stripe straight away, without waiting for the other providers.

## Decision

1. **One `Gateway` interface per provider** (`start`, `verify`, `notification`, `lookup`, `currencies`) under `Integrations/Services/Gateways`, and a `PaymentGateways` dispatcher that the published `PaymentLinks` contract calls. Billing never talks to a provider directly.
2. **Nine providers:** Paystack, PayFast, Stripe (Checkout Sessions), PayPal (Orders v2, captured on return), Yoco (Checkout API), Ozow, Peach Payments (Checkout V2), iKhokha and Netcash Pay Now. Each has a catalogue entry with set-up steps, key checks and a live **Test**.
3. **The provider's word, never the browser's:** a payment is recorded only when the provider confirms it, either by reading it back (`verify`) when the payer returns or from a signed notification. Each provider's own signature is checked (Stripe-Signature with a five-minute window, Standard Webhooks for Yoco, SHA-512 hash for Ozow, HMAC proof for Netcash, HMAC-SHA512 for Paystack, the signature and server check for PayFast). Amounts must match exactly; repeats record one payment.
4. **Per-attempt notification addresses** (`/billing/webhooks/{provider}/{attempt}`) plus one account-wide address per provider, matched by the provider's own reference.
5. **Only providers that take the invoice's currency are offered** (PayPal doesn't take rand; Stripe refuses currencies without minor units).
6. **Platform secrets stay out of code:** Netcash's software vendor key is the `NETCASH_VENDOR_KEY` setting; until it's set, Netcash says plainly it isn't ready.

## Consequences

- Stripe can be tested end to end in Stripe's test mode (`sk_test_…` keys, card 4242 4242 4242 4242).
- The other eight are built to each provider's documentation and tested against recorded responses; each still needs a first live test with real test keys.
- Adding a provider is one gateway class, one catalogue entry and one line in the dispatcher.
