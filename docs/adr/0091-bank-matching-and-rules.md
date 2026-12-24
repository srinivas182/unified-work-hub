# ADR-0091: Matching bank lines, and bank rules

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 33B

## Context

Bank lines from 33A must be matched to the books.

- Xero suggests matches mainly on equal amounts, applies bank rules, and lets its AI (JAX) reconcile by itself when it's highly confident. Users ask for matching by invoice number rather than amount, for auto-reconciling bank rules only, and for switching auto-reconcile on per rule, because automatic matches to invoices are sometimes wrong.
- Sage applies bank rules to incoming transactions and suggests the entries to create.
- CLAUDE.md: AI drafts, humans approve. Our matching is deterministic, not AI, but recording a payment against a client's invoice changes what the client owes, so it should be a person's decision unless it can't be anything else.

## Decision

1. **One matcher in Accounting** (`Matcher`) suggests, for each open line, best first:
   - an amount already in the books on this bank account (within 10 days, not reversed, not linked to another line);
   - a client invoice still owed (money in): the full amount, or part when the number is in the line;
   - a supplier invoice still unpaid (money out), by the same logic; what's been paid is the sum of bank lines matched to it;
   - the opposite amount in another of the company's bank accounts within 3 days (a transfer);
   - the most used bank rule that fits.
2. **"Sure"** means: the document number is in the line and the amount is the full amount owed; or a supplier's name plus the exact amount; or exactly one amount already in the books within 3 days; or a single transfer pair; or a rule. If two different answers are both sure, neither is.
3. **Who matches:**
   - When a statement comes in, amounts already in the books and rules set to "by itself" are matched with no person (audited with `auto: true`).
   - Everything else waits for a person: "Match" on a line, or "Match the N sure ones" for all sure lines at once.
4. **What a match posts:**
   - existing amount: nothing new; the line is linked to that entry;
   - client invoice: a payment is recorded in Billing through the `SalesDocuments` contract (by the person, with Billing's own permission check), and an entry Dr this bank, Cr Debtors, whose source is that payment, so the payment event finds it already posted;
   - supplier invoice: Dr Creditors, Cr this bank;
   - account or rule: Dr/Cr the account and this bank, splitting VAT at the standard rate when asked (VAT input or output);
   - transfer: one entry between the two bank accounts, linking both lines.
5. **Undoing a match** reverses what the match posted, removes a Billing payment it recorded, and frees the transfer's other line. An amount that was already in the books stays.
6. **Rules** are data: "contains" text, direction, optional amount range, account, VAT, and whether they match by themselves. A rule can be saved while putting a line to an account ("Do this by itself next time for lines with …"). Rules can't point at a bank account (moves between banks are transfers).
7. **New entry kinds:** `bank`, `supplier_payment`, `transfer`. Entries created by matching carry no source, so undoing and matching again posts afresh; the line keeps the link.

## Consequences

- Most lines in a normal month match in one or two presses, and nothing changes what a client owes without a person.
- Supplier invoices now have a paid amount in Accounting; Sprint 34's creditors build on it.
- `SalesDocuments` gains `openInvoices`, `recordPayment` and `removePayment`.
