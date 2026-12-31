# ADR-0163: A choice of card provider for subscriptions (Paystack or Stripe)

- Status: accepted (owner's request, 31 December 2026)
- Extends ADR-0076 (paying for packages).

## Context

HQ took subscription payments through Paystack only. The owner wants HQ to be able to use other providers too, Stripe first, and to test end to end without waiting for one provider's account.

## Decision

- **Test mode stays the default**: sign-up, trials, changing package, invoices and WhatsApp credit work with no keys and no money. The "Needed before testing" banner no longer lists payments.
- **Live mode uses the provider chosen** in HQ → Integrations → Our invoices → Card provider: Paystack or Stripe. A provider's test keys (sk_test_…) move no real money, so "live" with test keys tests the real card pages.
- **Stripe**: the first payment on Stripe Checkout saves the card (`setup_future_usage=off_session`); later charges are off-session PaymentIntents on that customer and card. Results are read back from Stripe (PaymentIntent search by our invoice reference), never from the browser. The webhook (`/api/v1/hq/webhooks/stripe`) is checked with Stripe-Signature (HMAC-SHA256 over `timestamp.body`, 5-minute tolerance). Stripe keys stay on the control plane (never sent to cells).
- A card saved with one provider is never charged through another: after a switch the customer pays once on the new provider's page.
- Each company's own payment gateways (Stripe, Yoco, PayFast… for its clients' invoices) are separate and unchanged: workspace → Settings → Integrations.

## Consequences

- More providers (PayFast tokenised payments, Peach) can be added behind the same `PaymentProvider` interface.
- Starting packages for testing come from `uwh:hq:sample-packages` (server job `sample-packages`): Starter R149, Growth R249, Business R399 a person a month, 30-day trial on Business, then Starter. HQ changes them on the Packages page.
