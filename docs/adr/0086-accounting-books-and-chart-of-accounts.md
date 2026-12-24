# ADR-0086: Books per company, a chart of accounts by industry, and closed months

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 32A

## Context

Sprint 32 brings the books inside the platform. The owners we build for are not bookkeepers. Leaders set up a chart for them: QuickBooks builds the starting chart from the industry picked at sign-up, and Xero and Sage start from a standard list and let you import your own. But the accounts arrive as a long, flat list of codes. Months are "locked" with lock dates that only advisers understand (Xero has two of them).

## Decision

1. **A new optional module, `accounting`.** It has its own permissions:
   - see the books;
   - manage the books;
   - reopen closed months;
   - post journals (Sprint 32B).

   Finance, owners, group admins and group finance get them by default; company admins and group executives can look.

2. **Books per company.** `acc_books` holds the chart the books started from, the year-end month (February by default, the most common in South Africa), the currency (ZAR), the first day the books track, and the lock date. Each group company has its own books; the group view comes in 32D and consolidation in Sprint 35.
3. **A chart of accounts by industry.** One shared base: bank, debtors, VAT input and output, a VAT control account, creditors, payroll taxes, retained earnings, opening balances, sales, cost of sales, running costs and intercompany loans. Each of six industries adds the accounts its owners look for: services, construction and trades, professional services, property, transport and logistics, trading. Accounts the platform posts to carry a **system key**. They can be renamed and renumbered, but not archived or moved to another type. Intercompany accounts are flagged for consolidation.
4. **Periods are months worked out from the year end, not rows.** Closing a month moves the lock date to the month's end. Nothing dated on or before the lock date can be posted (enforced in the service, and in the database from 32B). Reopening moves the lock date back. It needs the separate reopen permission and a reason, and the audit log keeps both dates and the reason. Retained earnings are worked out at report time, so there are no year-end closing entries to run.
5. **Plain words on screen:** "What you own", "What you owe", "Owners' share", "Income", "Costs". Each account has a one-line description, and the platform's own accounts show "Kept by the platform".

## Consequences

- Accounts with postings keep their type. The check uses the ledger's lines from 32B.
- Opening balances are a journal on the day before the start date (32B). Bulk import from Sage, Xero and QuickBooks comes in Sprint 36.
