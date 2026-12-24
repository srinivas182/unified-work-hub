# ADR-0088: Invoices, payments and supplier invoices post to the books by themselves

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 32C

## Context

Sprint 32's "done when" is that invoices and purchases post to the ledger automatically. The work already happens in Billing and Purchasing. Copying it into the books by hand is the double capture owners pay bookkeepers to avoid. Posting must never stop the work it comes from: an invoice must issue even if the books have a problem.

## Decision

1. **Accounting listens to the events Billing and Purchasing publish.**
   - It listens to invoice issued, payment received, payment removed (a new event) and supplier invoice confirmed, handled after the work is saved.
   - It reads document details through two new published contracts, `SalesDocuments` and `PurchaseDocuments`, never the other modules' tables.
2. **What posts where:**
   - Invoice: debtors (debit); income per line (credit, by the item's account or Sales); VAT charged (credit).
   - Credit note: the same, the other way round.
   - Payment: the bank, or the account chosen for the payment method (debit); debtors (credit).
   - Payment removed: the payment's entry is reversed.
   - Supplier invoice: the supplier's account or Cost of sales (debit); VAT paid (debit); creditors (credit).
   - Rounding cents land in Rounding, so every entry balances.
   - Client and supplier ids ride on the debtors and creditors lines for statements (Sprint 34).
3. **Once only.** Each document posts once. The source and kind are unique in the ledger, and posting again returns the entry already there.
4. **Closed months.** A document dated in a closed month posts on the first open day. The entry says so: "dated 28 Nov 2026; posted on the first open day because that month was closed". Nothing is lost, and nothing reopens.
5. **Before the books start.** A document dated before the books start is not posted; its effect belongs in the opening balances.
6. **Never stop the work.** If posting fails (a missing account, a database refusal), the reason is written to `acc_posting_issues`. The books page shows "1 thing couldn't post to the books", with the reason, a link to the document and _Try again_. A later success clears it.
7. **Catch-up.** Setting up the books posts everything since the start date at once ("…14 invoices, payments and supplier invoices since the start date are already in"). _Post what's missing_ runs the same idempotent pass.
8. **Where things land.** The owner chooses once, per item (an income account), per supplier (a cost or an asset such as equipment or stock) and per payment method (a bank or cash account). Unsuitable accounts aren't offered and are refused. Choices apply from then on; past amounts move with a journal.

## Consequences

- Entries posted by the platform can't be reversed in the books. They are put right where they came from (for example a credit note), and the entry links back to the document.
- Supplier payments and bank matching come in Sprint 33.
