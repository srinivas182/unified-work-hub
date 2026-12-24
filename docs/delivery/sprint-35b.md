# Sprint 35B: Budgets against actuals

- **Goal:** Plan the year in one press and see how you're doing at a glance.
- **Status:** Done. Decision: [ADR-0097](../adr/0097-budgets.md). Previews: [previews/sprint-35b](previews/sprint-35b/).

## Leader review

| Leader               | What they do                                                     | Their gap                                              | What we built                                                                               |
| -------------------- | ---------------------------------------------------------------- | ------------------------------------------------------ | ------------------------------------------------------------------------------------------- |
| Xero                 | Budgets from actuals with % adjustments; Budget Variance report. | Setting up and the variance report are separate steps. | "Last year's figures, plus 10%" in one press, and budget against actual on the same screen. |
| Sage Accounting (SA) | Budgets and budget reports.                                      | Variances as numbers only.                             | "Over budget", "less than planned", "as planned", in colour.                                |
| Spreadsheets         | Budgets apart from the books.                                    | Actuals copied in by hand.                             | Actuals live from the ledger.                                                               |

Sources: Xero blog and budgeting pages; Xero product ideas. Details in the [competitor review](competitor-reviews/sprint-35b-budgets.md).

## Built

- **Reports → Budget vs actual:**
  - with no budget yet: "Make a budget for this financial year" from last year's figures plus a percentage, or empty;
  - this month, year so far or whole year;
  - income, costs and profit against plan with progress bars;
  - each account: budget, actual, difference with "over budget", "under budget", "more than planned", "less than planned" or "as planned".
- **Change the budget:** a grid of accounts by month; type a year's amount and Spread, or change any month; saves as you go.

## Verified

- **From last year plus 10%:** April's R 10 000 sales become R 11 000 in April, May's R 4 000 rent becomes R 4 400; a second budget for the year is refused.
- **Spread and months:** R 120 000.05 spreads as R 10 000 a month with the 5 cents in February; twelve months of R 4 000 rent are kept; a bank account is refused.
- **Compare** March to May: sales R 25 000 against R 30 000 (worse), rent R 15 000 against R 12 000 (worse), profit R 10 000 against R 18 000.
- **Access:** staff can't see or change budgets; other groups see nothing, even in the database.
- **Web:** making the budget with 10%, over budget, 56% of plan.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Group consolidation (35C).
