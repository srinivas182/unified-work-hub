# ADR-0131: Partner programme and referral tracking

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 46A
- **Builds on:**
  - ADR-0021 (HQ on the control plane);
  - ADR-0076 (paying in rand);
  - ADR-0080 (rewards ledger).

## Context

Sprint 46 starts the partner programme with IT resellers, Ekasi first. The done-when: "a partner onboards a customer and is credited".

Leaders (monday.com, Xero) run referrals through PartnerStack:

- separate accounts;
- tiered or time-limited percentages;
- minimum payouts.

We want it built in, plain, and tied to what customers actually pay.

## Decision

1. **Partners live in HQ, on the control plane.** Each has:
   - a code (4 to 10 letters and numbers, like EKASI);
   - a share, default 20%, of what their customers pay us before VAT and after any rewards;
   - a number of months, default 12, counted from the customer's first payment.
2. **Referral is first touch.** The sign-up link carries `?ref=`.
   - The cell keeps the code on the sign-up request, then on the group.
   - It sends the code with the first directory sync.
   - The control plane stores it once, so a later sync can't change it.
   - `CustomerAdded` carries the code to HQ, which records the partner's customer.
   - An invitation from the partner has its own code (`EKASI-K7Q2M`), so the sign-up matches that invitation even if the business name typed differs.
3. **Credited when paid.**
   - When an HQ invoice is settled, `PartnerCommissions` adds the commission in the same transaction.
   - A unique invoice id makes it once per invoice.
   - Card checks, paused partners and invoices after the commission months earn nothing.
   - The partner gets an email at once.
4. **Partner portal at `partners.<platform domain>`** (routed by the edge to the control plane; `partners` and `hq` reserved as workspace names):
   - **Sign-in:** with a one-time emailed link (15 minutes). The answer never says whether an address is a partner. Session guard `partner`, separate from HQ staff.
   - **What partners see:** their link and code, what they're owed and have earned, and each customer's stage (invited, on free trial, paying), people, earnings and "earning until". Plus a statement.
   - **Inviting:** they invite a business by name and email with an optional note; the email carries the invitation's sign-up link.
5. **HQ → Partners** (finance, admins, owners manage; support can view):
   - add a partner (code suggested from the name);
   - change the share or months;
   - pause;
   - see customers and the statement;
   - record payouts made outside the app, which can't exceed the balance.

## Consequences

- **No third-party affiliate platform,** no tracking cookies, and no tax-reporting surprises. Payouts stay with HQ finance (EFT).
- **Customer data stays minimal.** HQ sees the workspace name, status and seats, as before. The partner sees only their own customers.
- **Planned (not this sprint):**
  - partner tiers (a higher share after more customers);
  - partner help access to a customer's workspace, with the customer's approval;
  - Paystack payouts.
