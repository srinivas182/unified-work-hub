# ADR-0093: Customer and supplier accounts, and ageing that agrees with the books

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 34A

## Context

Sprint 34 is done when the ageing reports and the VAT report agree with the accountant's check. Billing already has "Who owes us" (Sprint 22D): open invoices today, grouped by lateness. An accountant needs more:

- ageing on any date (month end, year end);
- ageing by due date or by invoice date (Xero offers both);
- suppliers too;
- proof that the ageing equals Debtors or Creditors in the books on that date, and each customer's or supplier's account with a running balance.

## Decision

1. **Ageing is built from the documents still open on the date:**
   - Debtors: Billing's `receivablesAsAt` contract gives issued invoices, less credit notes issued and payments received up to the date. Credit notes not against an invoice count as negative items.
   - Creditors: confirmed supplier invoices (with their due date, or 30 days after the invoice date when there is none), less what the bank paid against them (33B) up to the date.
2. **Buckets:** not due yet, 1–30, 31–60, 61–90, over 90 days, counted from the due date (default) or the invoice date. Customers with the oldest and largest amounts come first.
3. **The check against the books:** the Debtors (or Creditors) balance on the date equals the open documents plus anything posted there that isn't a document. That covers opening balances (less the invoices from before the books started, which the opening balance carries), journals posted straight to the account, and bank lines put straight to it. Each is shown as its own line. Any remaining difference is shown in amber with the amount.
4. **A customer's or supplier's account** is read from the ledger: every Debtors or Creditors line for that contact between two dates, with the amount brought forward and a running balance.
5. **Download for Excel:** the ageing as CSV, with cells starting with `= + - @` escaped.

## Consequences

- An accountant can tie the ageing to the trial balance on any date, and see why any amount differs.
- Billing's "Who owes us" stays for day-to-day collecting; Accounting's view is the one that ties to the books.
- Statements and reminders (34C) build on the same accounts.
