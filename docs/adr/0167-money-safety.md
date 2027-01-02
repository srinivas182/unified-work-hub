# ADR-0167: Money safety: never charge twice, never lose a payment

- Status: accepted (owner's decision, 2 January 2027: "fix all gaps, not only for Stripe but for other payments too")

## Context

A live review of HQ billing (what HQ charges workspaces) and of companies' invoice payment links (nine gateways) found gaps that could cost money or trust:

- A saved-card charge that timed out was counted as failed, so the next retry could charge a second time. Stripe charges carried no idempotency key.
- A bank asking the cardholder to approve a renewal (3-D Secure) was treated like a decline.
- Refunds and chargebacks made at the provider never reached HQ; events we didn't act on were answered with 400, so providers kept resending them and could switch the webhook off.
- Owners weren't warned before their saved card expired.
- On payment links: a client pressing Pay in two tabs could pay twice with nobody told; a payment the provider never reported stayed "waiting" for ever; an amount that didn't match was silently dropped; account-wide webhooks (Stripe, Yoco, Netcash) answered other payments on the same account with 400; clients could only pay the whole amount.

## Decision

HQ billing (Paystack, Stripe and test payments alike):

- Every saved-card charge has a reference unique to the attempt (`{invoice}-aN`), sent as the provider's idempotency key (Stripe `Idempotency-Key`; Paystack refuses a reference twice, and we then ask what happened to it).
- A timeout or provider error is **pending**, not failed: the invoice holds `pending_ref`, retries wait, and `RecheckCharge` asks the provider again after 10 and 30 minutes, then 1, 3, 8 and 12 hours. Paid settles it; after a day with no answer it counts as one failed try (a renewal) or simply doesn't happen (a change, add-on or credit bought just now). Only one check may record the failure.
- "Your bank wants you to approve" gets its own email with a one-tap link to pay and approve.
- Provider events are read into `ProviderEvent` (paid, refunded, disputed, ignored). Refunds are recorded on the invoice (part or whole); chargebacks mark it. Nothing is switched off by itself: HQ sees it on the customer's new Billing card and decides. Events we don't act on get 200.
- The card's expiry is kept; owners get one email about 30 days before it stops working, when a charge falls after it.

Company payment links (all nine gateways):

- Before starting a new payment, payments started in the last 30 minutes are checked with the provider, so a second tab can't pay again for something already paid.
- Every started payment gets a check (`billing_payment_checks`, an index without personal data like `billing_reminders_due`): `billing:check-payments` asks the provider after 10 and 30 minutes, then 1, 3, 6 and 12 hours; after two days it's closed as expired.
- If two payments really went through, both are recorded (the money arrived), the invoice shows how much was overpaid, and the person who sent it is emailed to refund or keep it as credit.
- An amount that doesn't match what we asked is never recorded by itself and never dropped: the attempt is marked for checking and finance is emailed with the provider's reference.
- Account-wide webhooks answer payments that aren't ours with 200; a made-up per-payment address is still refused.
- A company can let clients pay part of an invoice online, with a smallest amount (Settings → Billing details → Paying online). Off by default.

## Consequences

- No path charges a card twice for one attempt, and no money a provider took goes unrecorded or unflagged.
- Two more Stripe events are worth adding to HQ's webhook: `charge.refunded` and `charge.dispute.created` (Paystack sends refunds and disputes to the same webhook already).
- Bank-statement matching and supplier payments follow in R3.
