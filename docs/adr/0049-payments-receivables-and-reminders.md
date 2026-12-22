# ADR-0049: Online payments, who owes us, and payment reminders

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 22D

## Context

Issued invoices (ADR-0048) need to be paid, and late ones chased, without extra apps. Payment keys live on the Integrations page (ADR-0043); the decision was Paystack and Payfast first.

## Decision

1. **Integrations publishes `PaymentLinks`** (available, start, verify, notification). Provider protocols stay in Integrations, including Payfast's MD5 signature (the only place MD5 is allowed). Billing never sees keys.
2. **Paystack:** a transaction for the exact amount owed; the payer's email is required (Paystack sends the receipt). The result is checked with Paystack when the payer returns, and from Paystack's webhook signed with HMAC-SHA512 of the secret key.
3. **Payfast:** a signed checkout form with a notify URL per payment attempt; a notification counts only if its signature matches and Payfast's own validate endpoint answers VALID.
4. **Attempts and payments:** each try is a `billing_payment_attempts` row with our reference and amount. A payment is recorded only when the provider says paid for exactly that amount; repeats are ignored (one payment per attempt). Payments by hand (EFT, cash, card) can't exceed what's owed and can be removed; online ones can't.
5. **What's owed** = invoice total − issued credit notes − payments. `PaymentReceived` is published for the ledger (Sprint 32).
6. **The client's invoice page** (`/i/{token}`, hashed 48-character token, rate-limited) shows the invoice, what's owed, pay buttons for connected providers and EFT details.
7. **"Who owes us"** groups unpaid issued invoices by days late (not due, 1–30, 31–60, 61–90, over 90) with totals per client.
8. **Reminders:** each company picks days around the due date (default −3, 0, 7, 14) and can turn them off. A no-RLS due table wakes workspaces every 15 minutes; each reminder goes at 09:00 SA time, WhatsApp first (template `uwh_payment_reminder`) when the client has a cell number and WhatsApp is connected, otherwise email, always with a fresh pay link. Sending stops as soon as nothing is owed; "Remind now" sends one by hand.
9. **Sending invoices** by email (PDF attached, `DocumentEmail` shared with quotes), WhatsApp (template `uwh_invoice`) or a link.

## Consequences

- Ozow, Yoco and Peach stay connectable but don't take invoice payments yet.
- Paystack webhooks need the company to paste the webhook address into Paystack once; without it, the return check and "Remind now" still work.
- Three WhatsApp templates (`uwh_quote`, `uwh_invoice`, `uwh_payment_reminder`) need Meta approval once.
