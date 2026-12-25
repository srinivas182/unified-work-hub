# ADR-0109: The finance dashboard

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 39A

## Context

Owners open Accounting to answer a handful of questions:

- How much cash do we have, and for how long?
- Who owes us, and is it late?
- What do we owe?
- What's due to SARS, and when?
- Are we making money?

The answers were spread over the Bank, Customers, VAT and Reports tabs.

## Decision

1. **An Overview tab opens Accounting.** It has six tiles, each with one number, a line on what it means, and a link to the detail:
   - **Cash in the bank:** with the number of months of costs it covers, at the last three full months' pace.
   - **Customers owe you:** what's overdue and what's over 60 days.
   - **You owe suppliers:** what's past due.
   - **Due to SARS:** PAYE, UIF and SDL with the EMP201 date (the 7th, or the working day before), and VAT.
   - **Owed to staff and funds.**
   - **Profit this year so far.**
2. **Charts:** income and costs for the last 12 months, and payroll cost each month.
   - They use the platform's chart style: thin marks, one axis with round numbers, a legend with totals, a tooltip with the month's profit, and a table view.
   - A list of the customers who owe the most, with how overdue they are.
3. **Read from the books only** (`accounting/dashboard`):
   - **Balances and monthly movements:** from the ledger, in one grouped query.
   - **Owed both ways:** from the same ageing the Customers and Suppliers tabs use.
   - **Agreement:** the dashboard therefore always agrees with the reports.
   - **Posting problems:** if anything failed to post, the dashboard says so.
4. **Access:** the same as the books (`accounting.books.view`).

## Consequences

- One screen answers the first questions, and every number links to where it can be acted on.
- **Still to come:** a cash forecast from invoices and bills due (Xero has one), considered after Sprint 39.
