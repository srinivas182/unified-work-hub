# Sprint 33B: Matching bank lines

- **Goal:** Match money in and out to the books, mostly by itself, never wrongly by itself.
- **Status:** Done. Decision: [ADR-0091](../adr/0091-bank-matching-and-rules.md). Previews: [previews/sprint-33b](previews/sprint-33b/).

## Leader review

| Leader          | What they do                                                                               | Their gap                                                                                               | What we built                                                                                                           |
| --------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Xero (JAX)      | Suggests matches mostly on equal amounts; bank rules; AI reconciles when highly confident. | Users report invoices matched wrongly, and ask for invoice-number matching and auto-reconcile per rule. | Matching on the document number in the line; "by itself" switched on or off per rule; invoices always wait for a click. |
| Sage Accounting | Bank rules applied to incoming transactions, entries to create suggested.                  | Rules only; invoices and transfers are matched by hand.                                                 | Client and supplier invoices, transfers between your own accounts and rules, all suggested together, best first.        |
| QuickBooks      | Rules and matching to open invoices and bills.                                             | A long review list.                                                                                     | The best match on each line in plain words, and "Match the 6 sure ones" in one press.                                   |

Sources: Xero bank reconciliation pages and product ideas; Sage help on bank rules. Details in the [competitor review](competitor-reviews/sprint-33b-bank-matching.md).

## Built

- **Each line shows its best match:**
  - "Sure: Payment for EKA-INV-0042 · Acme Construction";
  - "Maybe: Already in the books: Loan from Gatsheni Holdings".
    One press matches it.
- **"Match the 6 sure ones"** when lines can only be one thing: the document number is in the line, a rule fits, or the amount is already in the books.
- **When a statement comes in:** amounts already in the books, and rules set to "by itself", match straight away ("23 brought in. 9 matched by themselves.").
- **"Something else" / "Find a match"** opens the line:
  - what it could be, with links to the invoice;
  - or put it to an account, with "The amount includes VAT (15%)" and "Do this by itself next time for lines with DEBIT ORDER TELKOM";
  - or leave it out.
- **Client invoices:** matching records the payment on the invoice and posts it to this bank. **Supplier invoices:** paid in full or in parts, never more than owed. **Transfers** between your own accounts become one entry.
- **Bank rules** read as sentences ("When money out says "SERVICE FEE", put it to 6100 Bank charges"), with "By itself" on or off and remove.
- **Undo match** takes out what the match put in the books, including a payment it recorded on an invoice.

## Verified

- **Client invoice:** the line with the number is sure, a bare deposit of the same amount is only a maybe; matching records R 1 150 on the invoice and posts Dr Bank, Cr Debtors once, even after the payment event; undo removes the payment and reverses the entry, and the suggestion comes back.
- **Already in the books:** a payment recorded by hand on the 18th matches the statement line on the 19th by itself.
- **Supplier invoice:** R 500 part payment (Dr Creditors, Cr Bank), then the R 650 rest by name and exact amount is sure; R 900 is refused as more than is owed.
- **Rule with VAT:** R 1 299 splits into R 1 129.57 and R 169.43 VAT input; next month's TELKOM line matches by itself, a TELKOM refund (money in) doesn't.
- **Transfer:** FNB out and Capitec in become one entry, Dr 1010, Cr 1000; undo frees both.
- **Two possible answers:** with two invoices of the same amount, only the line naming one is sure.
- **Refused:** wrong direction, the bank itself as the account, matching twice, a rule pointing at a bank account. Staff see nothing; another group gets not found and sees no rules.
- **Web:** best match on each line, one-press match, match the sure ones, putting a line to an account with VAT and a rule, leaving a line out.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Reconciling a month against the statement balance and signing it off; bank feeds (33C).
