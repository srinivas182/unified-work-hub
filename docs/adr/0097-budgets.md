# ADR-0097: Budgets against actuals

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 35B

## Context

Owners want to plan the year and see how they're doing. Xero's Budget Manager and Budget Variance report do this; its newer budgets build from actuals with adjustments by amount or percentage. Users still ask for simpler set-up from last year and for year-to-date views.

## Decision

1. **One budget per company per financial year** (`acc_budgets`), month by month per income and cost account (`acc_budget_lines`, month 1 = the first month of the financial year). Amounts are positive for income earned and cost spent.
2. **Starting:** from last year's actuals month by month, plus or minus a percentage, or empty.
3. **Changing:** a row's twelve months, or a year's amount spread evenly (the last month takes the cents left over). Each change saves straight away.
4. **Budget against actual** for this month, the year so far or the whole year: per account the budget, the actual from the ledger, and the difference marked better or worse (more income, or lower costs, is better); totals for income, costs and profit with progress against plan.
5. **Permissions:** viewing with `accounting.books.view`, making and changing with `accounting.books.manage`. Budgets are company-scoped with RLS.

## Consequences

- A useful budget takes one press, and the comparison is always current.
- Budgets per department or project, and forecasts that combine actuals with the rest of the budget, can come later.
