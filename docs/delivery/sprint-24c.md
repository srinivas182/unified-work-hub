# Sprint 24C: Live cost against budget, billable hours to invoices

- **Goal:** See while a job runs whether it will make money, get warned before it goes over, and bill the hours without retyping.
- **Status:** Done.
- **Done when:** A project shows live cost against budget from timesheets and purchases (Sprint 24 "done when"); the owner is warned at 80% and when over; finance puts the billable hours on a draft invoice in one press.

Competitor review: [sprint-24c](competitor-reviews/sprint-24c-job-costing.md). Previews: [previews/sprint-24c](previews/sprint-24c/). Decision: [ADR-0056](../adr/0056-job-costing.md).

## Leader review (summary)

| Leaders do                                                                                                                                         | Their gap                                                                                                                                                           | We built                                                                                                                                                                                                                         |
| -------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Simpro, ServiceTitan, Housecall Pro, Xero Projects, Harvest: budget vs actual per job, labour and materials, threshold alerts, invoice from hours. | Costing often after the fact in accounting; alerts on hours or fees but not open purchase orders; enterprise or per-user pricing; billing hours is a separate step. | Live cost = labour at the logged rate + purchases spent + still on order; amber/red with advice and one alert per level; health (not money) on the timesheet row; private rates; billable hours to a draft invoice in one press. |

## Delivered

- **API:** rates per person with a company default (sensitive permission); each entry keeps its rates; job budgets in rand and hours with a warning level; job and project cost (labour, purchases spent and on order, forecast, health, billable not invoiced); alerts on time saved and supplier invoices confirmed; health for lists and timesheet rows; billable hours to a draft invoice (`Billing\Contracts\InvoiceDrafts`), entries locked while invoiced and freed when the draft is deleted (`InvoiceDeleted`); `Purchasing\Contracts\JobPurchases`; three assistant actions.
- **Web:** a Cost card on every job and project (stacked bar with legend, budget form, over-budget advice, "Put on a draft invoice"); budget health on the Projects list; health chips on timesheet rows; the Hourly rates page.

## Verified

- **API:** 4 feature tests: rates kept private and entries keep their logged rate; purchases plus labour, amber then red with one notification per level, health on timesheet rows; billable hours to a draft invoice once, entries locked, freed when the draft is deleted, missing rates named; company and workspace isolation (cross-tenant). Full suite 554 passed; PHPStan level 8 clean.
- **Web:** 4 tests: cost in plain words and saving a budget; billing hours opens the draft; hidden without permission; saving a rate.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** the number owners care about is on the job they're already looking at, it includes orders not yet invoiced, and it warns the right people once. Billing hours is one press with a draft to check.
- **Not 10:** overheads and stock materials aren't in job cost yet; there's no cost-to-complete forecast from remaining planned hours.
