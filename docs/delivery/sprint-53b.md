# Sprint 53B: Numbers on every page (part 2: money and stock)

- **Goal:** The money and stock pages open with their numbers, in rands, and a chart.
- **Status:** Done. 53C (industry pages and Home) is next.
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md), section "Sprint 53B".
  - Previews: [previews/sprint-53b](previews/sprint-53b/) (sample data).

## Leader review

| Leader | What they do                                                                       | Their gap                                                                          | What we built                                                                      |
| ------ | ---------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| Xero   | Homepage widgets: invoices owed (with overdue), bills to pay, expense claims, bank | One homepage, away from quotes, purchases, stock and contracts; no SA payroll view | Numbers on seven money pages, including net pay and what goes to SARS from payroll |

Details in the [competitor review](competitor-reviews/sprint-53b-money-numbers.md).

## Built

- **Quotes:** with clients now and their value, won in the last 90 days, waiting for approval; sent each week; by where they stand.
- **Invoices:** owed to you, late (share of what's owed), invoiced and paid this month; invoiced each week; what's owed by how late.
- **Purchases:** orders waiting for goods, still to arrive, past the expected date, requests to approve, supplier invoices to check; ordered each week.
- **Expenses:** waiting for approval, approved still to pay, paid back and claimed this month; by category.
- **Payroll:** people on payroll, net pay and to SARS on the last run, runs not finished; where the money goes.
- **Stock:** items, at or below reorder level, stock value at cost, moves; value by category.
- **Contracts:** active, ending in 90 days, notice due or overdue, value per year; by who they're with.
- Rands read as "R 295 270" on tiles, axes and bars. Pages with their own number cards (expenses, stock, contracts) show "Trends" only.

## Verified

- **Every page answers** with tiles and eight weeks.
- **Contracts:** a lease whose notice date has passed counts as notice due; monthly values are counted as twelve months in the value per year.
- **Expenses:** staff see only their own claims; finance sees everyone's, by category in rands.
- **Access:** staff can't see payroll or invoice numbers; another workspace can't see these numbers.
- **Web:** trend and split only, in rands, where a page has its own cards.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1100 of 1100 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For the owner:** cash in, cash out and what needs a decision, on the page where they act on it.
- **For finance:** what's late and what's waiting, without running a report.

## Planned

- **53C:** property, delivery, field visits, bookings, assets, devices, compliance, documents, leave, staff, key dates; Home tiles per industry.
