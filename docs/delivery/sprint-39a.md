# Sprint 39A: Finance dashboard

- **Goal:** Accounting opens on the answers owners want first.
- **Status:** Done. Decision: [ADR-0109](../adr/0109-finance-dashboard.md). Previews: [previews/sprint-39a](previews/sprint-39a/).

## Leader review

| Leader           | What they do                                               | Their gap                             | What we built                                                              |
| ---------------- | ---------------------------------------------------------- | ------------------------------------- | -------------------------------------------------------------------------- |
| Xero             | Bank, invoices owed, bills, six months of cash in and out. | Nothing on SARS or staff; six months. | SARS due with its date, staff and funds owed, 12 months, payroll by month. |
| QuickBooks, Sage | P&L, expenses, invoices, bank.                             | Payroll is separate.                  | Payroll from the same books.                                               |

Details in the [competitor review](competitor-reviews/sprint-39a-finance-dashboard.md).

## Built

- **The Overview tab** (Accounting opens on it):
  - six tiles, each with one number, what it means, and a link to the detail;
  - income and costs for the last 12 months, with the month's profit on hover;
  - payroll cost each month;
  - who owes you the most;
  - a note when something couldn't post.
- **The dashboard data:** read from the ledger and the ageing, so it always agrees with the reports.

## Verified

- **Cash:** R100 000 of capital, less R15 000 rent, leaves R85 000 in the bank.
- **Owed to you:** an invoice from June is R1 150 overdue and over 60 days. With November's, R3 450 is owed in total.
- **SARS:** July salaries leave R3 735.24 of PAYE, UIF and SDL due by 7 December 2026, and VAT of R450.
- **Staff:** R21 441.88 of salaries is owed to staff.
- **Months:** July's costs and payroll are R25 177.12, June's income is R1 000 and November's is R2 000.
- **Year so far:** the profit adds up, and the months of costs covered matches the last three months.
- **Access:** staff and other groups can't see it.
- **Web:**
  - short rands on the axes;
  - the tiles' figures, overdue and SARS lines, and the oldest debt;
  - the chart's description;
  - "Chase payments" opens Customers.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 897 of 897 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- 39B: finance audit trail review.
- 39C: performance testing and the specialist sign-off pack.
