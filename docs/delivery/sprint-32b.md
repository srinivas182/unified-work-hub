# Sprint 32B: Journals and the general ledger

- **Goal:** Books an accountant can trust without extra checks, and an owner can't break by accident.
- **Status:** Done. Decision: [ADR-0087](../adr/0087-general-ledger.md). Previews: [previews/sprint-32b](previews/sprint-32b/).

## Leader review

| Leader            | What they do                                                                                 | Their gap                                                                | What we built                                                                                                    |
| ----------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------- |
| QuickBooks Online | Reverse a journal to fix a debit/credit error, or delete it permanently if it was a mistake. | A deleted entry is gone from the books; only the audit log remembers it. | Nothing can be deleted or changed, even directly in the database by the app's own user. Mistakes are reversed.   |
| Xero              | Manual journals, including auto-reversing ones.                                              | A reversal on the same date hides both journals from the list.           | Reversals stay listed, struck through and linked both ways; dated today if the month is closed.                  |
| Sage Accounting   | Journals, trial balance and account history as separate reports.                             | Moving between them means re-running reports.                            | Click any trial balance line for that account's history, with the balance brought forward and a running balance. |

Sources: QuickBooks Help (reverse or delete a journal entry; audit log for deleted transactions); Xero Product Ideas (manual journals and reversals).

## Built

- **Journals:** every entry, newest first, with filters (by hand, invoices, payments, supplier invoices, opening balances, reversals) and search. Entries posted by the platform carry a robot mark. Click one for its lines, who posted it and links to its reversal.
- **New journal:** pick accounts from a grouped list and type debits or credits (typing in one side clears the other). The totals check themselves as you type ("Out by R 50.00: debits are more", then "Balanced"), and _Post journal_ lights up only when they agree.
- **Reverse:** one button with a reason. The original is struck through and both entries link to each other.
- **Opening balances:** balance-sheet accounts with amounts as owners say them. "The difference goes to Opening balances so the books add up." Saving again replaces the set cleanly.
- **Trial balance:** at any date, grouped by type, with a green "Balances" badge. Click an account for its history.

## Verified

- **Posting:**
  - balanced journals get J-000001, J-000002 and so on, and show who posted them;
  - unbalanced, one-sided or both-sided lines are refused in plain words;
  - so are lines dated before the books start, and accounts from other books.
- **The database itself refuses:**
  - an unbalanced insert;
  - changing or deleting lines;
  - changing or deleting an entry;
  - inserting into a closed month.
- **Reversals and opening balances:**
  - a reversal in a closed month is dated today, links both ways, and can't happen twice;
  - opening balances put the difference in Opening balances, and replacing them leaves one live set.
- **Reports and accounts:**
  - the trial balance balances, with last year's profit in retained earnings;
  - the account history's brought-forward and running balances are right;
  - an account with amounts keeps its type.
- **Permissions and isolation:**
  - company admins see but can't post or reverse; staff can't see;
  - another workspace can't read or reverse.
- **Web:** the journal form's live balance check, posting and opening the new entry; the balanced trial balance.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** The form tells you what's wrong before you post, and nothing posted can quietly disappear.

## Next

32C: invoices, credit notes, payments and supplier invoices post themselves.
