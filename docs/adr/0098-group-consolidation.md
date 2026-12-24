# ADR-0098: Group consolidation

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 35C

## Context

A group like Gatsheni Holdings needs one profit and loss and one balance sheet for the whole group, with what the companies charge, lend and owe each other taken out. Xero still treats each organisation on its own and leaves consolidation to add-ons such as Fathom, Joiin and Syft. QuickBooks offers it in Intuit Enterprise Suite and in QuickBooks Online Accountant's multi-entity reports. Sage Intacct removes inter-entity receivables and payables automatically. Advisers in Xero's ideas forum suggest removing intercompany amounts in the reporting layer, not in the ledgers.

## Decision

1. **Report-time consolidation.** The group profit and loss and balance sheet are worked out from each company's ledger when asked. Nothing is posted to any company's books and there is no separate elimination company.
2. **Which accounts are removed.** Accounts marked `intercompany` (the chart templates mark 1600 "Loans to group companies" and 2600 "Loans from group companies"; owners can mark others, such as management fees). Their whole balance is taken out, shown in a "Between companies" column.
3. **Lines are merged by code and name** within each statement section, with a column for each company, the amount taken out, and the group total.
4. **When the two sides don't agree:** on the balance sheet the gap appears in equity as "Loans between group companies that don’t agree", so the group still balances; on the profit and loss the gap is shown under the table. Either way the screen says how far apart the sides are and what to check.
5. **Scope.** Only companies the person can see the books of are included. Companies with no books are named as "not included yet". All companies report in rand. Every company is treated as wholly owned, so there are no minority interests.
6. **Access.** `accounting.books.view` in each company. The data is read through the same tenant-scoped ledger as each company's own reports (RLS).

## Consequences

- The group view is always up to date and can't drift from the companies' books.
- Removing whole intercompany accounts relies on those accounts being used only for business between group companies. The badge and the agreement check make mistakes easy to spot.
- Part-owned companies, other currencies and matching individual intercompany transactions can come later.
