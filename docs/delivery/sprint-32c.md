# Sprint 32C: Automatic posting

- **Goal:** Invoices and purchases post to the ledger automatically (Sprint 32's "done when").
- **Status:** Done. Decision: [ADR-0088](../adr/0088-automatic-posting.md). Previews: [previews/sprint-32c](previews/sprint-32c/).

## Leader review

| Leader                | What they do                                                            | Their gap                                                                                  | What we built                                                                                          |
| --------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------ |
| Xero / QuickBooks     | Invoices and bills post when they're raised inside the accounting tool. | Work done elsewhere (quotes, jobs, purchase orders) has to be synced in or captured again. | The hub is where the work happens; it posts from there with no second capture.                         |
| Sage with job add-ons | Add-ons sync invoices in; sync errors wait in a log someone must check. | Errors are found late, if at all.                                                          | Anything that couldn't post sits at the top of the books with the reason, a link and _Try again_.      |
| Lock dates (Xero)     | Changes dated on or before the lock date are refused.                   | A late supplier invoice can't be entered without reopening the period.                     | It posts on the first open day, saying when it was dated, so nothing reopens and nothing goes missing. |

Sources: as for 32A and 32B (QuickBooks Help, Xero lock dates via Xero app partners).

## Built

- **Posting:** issued invoices, credit notes, payments (and removals) and confirmed supplier invoices post by themselves with a robot mark. Each opens with its lines and an _Open the invoice_ link back.
- **Catch-up:** setting up the books brings in everything since the start date and says how many were posted.
- **Couldn't post:** shown above the books with the reason, a link and _Try again_. Issuing the invoice is never stopped.
- **Where things land:** choose once per item, supplier and payment method. Only accounts that fit are offered, and the default is shown.

## Verified

- **Invoice:** an issued invoice posts once (debtors 1 150, VAT 150, Sales 1 000); posting it again changes nothing.
- **Credit note:** posts the other way round.
- **Items:** an item's income lands where the owner chose; an expense account is refused for an item.
- **Payments:**
  - EFT goes to the bank and cash to petty cash once chosen; a non-bank account is refused for a payment method;
  - removing a payment reverses its entry;
  - the trial balance still balances.
- **Supplier invoice:** posts to VAT paid and creditors, with the cost in the supplier's chosen asset account.
- **Catch-up:** setting up the books after the fact posts the invoice and payment since the start date, skips the one dated before it, and posts nothing twice.
- **Closed month:** an invoice dated in a closed month posts on the first open day, saying so.
- **Failures:** a missing system account is written down as an issue while the invoice still issues; _Try again_ posts it and clears the issue.
- **Permissions:** company admins see where things land but can't change it or run catch-up; unknown methods and other books' accounts are refused.
- **Web:** the couldn't-post list with _Try again_; choosing a supplier's account from fitting accounts only.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** The books keep themselves; the only thing to do is answer the rare "couldn't post".

## Next

32D: invoices in the Peppol / EN 16931 structure, and the group's books side by side.
