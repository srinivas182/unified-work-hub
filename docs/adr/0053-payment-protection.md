# ADR-0053: Protecting supplier payments: bank changes, duplicates and three-way matching

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 23D

## Context

Most supplier payment fraud ends with an email asking to pay a "new account". Duplicate invoices and bills for goods that never arrived are the other common losses. 23C brought invoices in; this sprint stops the wrong ones being paid.

## Decision

1. **Bank details are a record with a status.** Each supplier has bank accounts (`pending`, `verified`, `rejected`, `replaced`). Account numbers are encrypted and only the last four digits are ever shown. Staff (with `purchasing.supplier.manage`) or the supplier in the portal (who must attach their bank's confirmation letter) can ask for new details. A request never changes anything by itself.
2. **Checked by phone, by someone else:**
   - Every request records the supplier's phone number on file _at that moment_, so a number in the same email can't be used.
   - A different person from whoever asked must tick that they phoned that number and the supplier confirmed. If there was no number on file, they must say where they found one.
   - Only then does the account become verified, and the old one is replaced.
   - The supplier's contact on file is emailed about each request and each change.
3. **Payment hold:** while a supplier has a pending change, their invoices show "Don't pay yet". The supplier list flags them.
4. **Checks on every supplier invoice before confirming:**
   - _duplicate_: the same number from the same supplier, after removing spaces, dashes, "INV" prefixes and leading zeros. This blocks.
   - _same file_: the same file arrived before (SHA-256). This blocks.
   - _look-alike_: the same supplier and amount within 7 days. This warns.
   - _no purchase order_: this warns.
   - _more than was ordered_, counting earlier confirmed invoices on the order: this warns.
   - _more than has arrived_, the three-way match against goods received: this warns.
   - _bank change not checked_: this warns.
   - A tolerance (default R1, set per company) absorbs rounding. A clean match shows "Matches the order and what arrived".
5. **Warnings need a reason; blocks can't be passed.** Confirming with standing warnings answers 422 `checks` listing them. Each reason is kept on the invoice (who and when) and in the audit log. Duplicates answer 422 `duplicate`, and should be rejected instead.

## Consequences

- Payments themselves (and confirmation-of-payee with a bank, if an SA service becomes available) come with the ledger and banking sprints (32–33). The hold flag and verified account are ready for them.
- Segregation is enforced for bank changes now; approval limits on paying invoices come with payments.
