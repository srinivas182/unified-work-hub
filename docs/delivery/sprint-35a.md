# Sprint 35A: Profit and loss, balance sheet and cash flow

- **Goal:** The three statements for each company, live from the books, that check themselves.
- **Status:** Done. Decision: [ADR-0096](../adr/0096-financial-statements.md). Previews: [previews/sprint-35a](previews/sprint-35a/).

## Leader review

| Leader               | What they do                                                           | Their gap                                  | What we built                                                                                                      |
| -------------------- | ---------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ |
| Xero                 | Profit and loss, balance sheet, cash flow and budget variance reports. | Accounting headings; checks are up to you. | Plain headings, "It balances", and "Agrees with the change in your bank accounts" on the page.                     |
| Sage Accounting (SA) | Standard financial reports.                                            | You pick the comparison period yourself.   | The month before for a month, the same dates last year for a year so far, with "This period" and "Before" columns. |
| Accountants in Excel | Rebuild statements from a trial balance.                               | Monthly, by hand.                          | Live from the books, with Download for Excel.                                                                      |

Sources: Xero financial reporting page; Xero's cash flow statement guide. Details in the [competitor review](competitor-reviews/sprint-35a-statements.md).

## Built

- **Reports tab** in Accounting with **Profit and loss**, **Balance sheet** and **Cash flow**; this month, last month, this financial year, last financial year, or chosen dates; Download for Excel.
- **Profit and loss:** income, cost of sales, gross profit, expenses, other income and costs, net profit (or net loss), with the comparison column.
- **Balance sheet:** "What you own now", "What you own for longer", "What you owe now", "What you owe later", equity with earlier years' retained earnings and "Profit this year so far"; totals and "It balances".
- **Cash flow:** from running the business (profit, customers, suppliers, VAT and other items), investing, financing; cash at the start and end; "Agrees with the change in your bank accounts".
- **Set-up** now groups the chart of accounts, where things land, opening balances and months, so Accounting's tabs stay on one line.

## Verified

- **Profit and loss:** this year R 30 000 income less R 12 000 cost of sales gives R 18 000; last year R 20 000 less R 8 000 rent gives R 12 000; this year compares with the same months last year, June with May.
- **Balance sheet** at 31 August: assets R 107 000 (bank R 82 000, debtors R 10 000, laptop R 15 000), liabilities R 27 000, equity R 80 000 (capital R 50 000, earlier years R 12 000, this year R 18 000); it balances.
- **Cash flow:** profit R 18 000, customers −R 10 000, suppliers +R 2 000, laptop −R 15 000, loan +R 25 000 = +R 20 000, from R 62 000 to R 82 000; it agrees; the CSV has the total.
- **Access:** staff and other groups can't see reports.
- **Web:** gross and net profit, "It balances", the cash flow agreement.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Budgets against actuals (35B); group consolidation (35C).
