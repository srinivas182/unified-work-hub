# ADR-0076: Subscriptions in rand

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 29C

## Context

After 29B a workspace can try everything free, but nobody can pay. South African businesses pay software by card or debit order. Many have no company card, and leaders such as Xero take only cards here. Card details must never touch our servers. VAT invoices must meet SARS rules. A failed payment should fix itself, not create a support call.

## Decision

1. **Money lives at HQ (control plane).** The workspace's Settings → Your package page asks HQ through the cell, with a signed call (`/internal/v1/billing/groups/{group}/…`). A cell may ask only about its own workspaces. HQ only ever sends the owner back to the workspace's own address.
2. **One way to talk to payment providers** (`Hq\Services\Billing\PaymentProvider`): pay on the provider's page, check, charge a saved token, refund a check, and read a signed notification.
   - **Test** (the default) runs every step with no money moving, so staging and demos work end to end.
   - **Live** uses **Paystack** for cards. The secret key is set in HQ → Platform keys, and the webhook is HMAC-SHA512 signed.
   - **Debit orders** use the same interface. They go live once a provider (Stitch or Netcash) is chosen and its adapter added. Until then live mode offers cards only.
   - We store only the provider's token (encrypted) and a label such as "Visa •••• 4081". We never store a card or account number.
3. **Prices and VAT.**
   - Price per person a month, before VAT; 15% VAT added only when our VAT number is set in HQ.
   - The first payment starts a monthly period on that day.
   - A bigger package or more people part-way through is charged at once for the days left (to the saved method if there is one). A smaller package or fewer people waits for the next charge, so nothing paid is lost.
   - Guests stay free.
4. **Invoices.**
   - Numbered from an identity column (`UWH-2027-000001`), in order, never reused.
   - A tax invoice when we're registered: our name, address and VAT number; the customer's name, address and VAT number; date, period, lines, VAT and total.
   - Emailed as a PDF when paid, and downloadable from the page.
5. **Failed payments** (daily HQ run at 06:05, no commands to run):
   - The charge is tried again 1, 3 and 5 days later. The workspace shows "past due" to owners with a one-tap fix, and nothing is locked.
   - The email says when we'll try again. It links straight to "Pay with another card", and from the second failure offers "Switch to a debit order".
   - Paying the open invoice puts everything back at once.
   - After 14 grace days the workspace moves to the after-trial package (29B) and keeps its work.
6. **Stopping** takes effect at the end of the paid month and can be undone until then.

## Consequences

- Live debit orders need the provider choice. Note that DebiCheck can't debit company bank accounts (Netcash), so business customers will use a registered mandate or the provider's equivalent.
- Changing or stopping happens only on the page; HQ staff can still set a package by hand (Customers).
- Annual billing, coupons and credit notes are left for later (Sprint 34 brings credit notes).
