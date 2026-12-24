# ADR-0087: A general ledger that is only ever added to

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 32B

## Context

Books are only trustworthy if what was posted stays posted. QuickBooks lets anyone with access delete a journal entry permanently, and the deleted entry then survives only in the audit log. Xero hides a reversal posted on the same date as its original from the journal list, along with the original. We want an accountant to trust the ledger without extra checks, and we want an owner to be unable to break it by accident.

## Decision

1. **Entries and lines** (`acc_entries`, `acc_lines`):
   - Each company numbers its entries J-000001 onwards. The number comes from a counter on the books row, locked per company.
   - Every line is a debit or a credit, never both and never negative. The database enforces this with a check constraint.
   - A line carries its date, so reports read one table.
2. **The database refuses what must never happen**, for everyone except the schema owner (migrations, a group restore):
   - **Unbalanced entries.** A statement-level trigger checks every entry an insert touches: debits equal credits, with at least two lines.
   - **Any change or deletion of lines.**
   - **Any change to an entry**, except marking it reversed.
   - **Anything dated on or before the lock date.**

   The service checks the same things first, so people see plain words ("Out by R 50.00: debits are more") instead of a database error.

3. **Mistakes are put right with reversals:**
   - The same lines with the sides swapped, pointing back at the original. The original shows "Reversed by J-…" and is struck through in the list.
   - A reversal is dated the original's date, or today if that month is closed.
   - Only entries posted by hand (journals, opening balances) can be reversed here. Entries posted by the platform are put right where they came from, for example with a credit note (32C).
4. **Opening balances.** A guided form lists the balance-sheet accounts and takes amounts as owners say them: money in the bank, money owed to you, money you owe. The entry is dated the day before the books start, and any difference goes to Opening balances. Saving again reverses the earlier entry and posts the new one, so there is only ever one live set.
5. **Reports read the lines:**
   - **Trial balance:** at any date. Income and costs count from the start of the financial year, earlier years' profit appears in retained earnings, and nothing is closed off at year end.
   - **Account ledger:** each account's lines with the balance brought forward and a running balance.
6. **Permissions.** Posting and reversing need `accounting.journals.post`. Seeing journals and reports needs `accounting.books.view`. Every journal posted or reversed by hand is audited with its reason.

## Consequences

- Restoring a group (Sprint 31B) still works, because the owner role is exempt.
- An entry with no lines can't be created through the service. Inserting one by hand would do no harm (it has no amounts), so it isn't policed in the database.
