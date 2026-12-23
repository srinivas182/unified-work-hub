# Competitor review: job costing and billing hours (Sprint 24C)

| Product       | What they do                                                                                     | Gap for our customers                                                                                  |
| ------------- | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------ |
| Simpro        | Budget vs actual per job, WIP and cost-to-complete, progress claims.                             | Built for larger contractors; heavy setup and per-user pricing.                                        |
| ServiceTitan  | Real-time job costing for home services, labour and materials.                                   | Enterprise pricing; US-centric; a separate system from group-wide workflows.                           |
| Housecall Pro | Labour, material and expense per job with plan vs actual ($59–$299/month).                       | Single company; costs mostly after the fact; no purchase orders still open in the forecast.            |
| Xero Projects | Estimates vs actual costs, time and expenses, invoice from a project.                            | Lives in accounting; time entry is basic; no warnings to the team as they log.                         |
| Harvest       | Hour and fee budgets, live timesheet warnings, email alerts at a threshold, invoices from hours. | Alerts cover hours or fees, not purchases; fee budgets don't alert; separate from jobs and purchasing. |

## What we built instead

- Cost from timesheets (at the rate each hour was logged at) plus purchases spent and still on order, live on every job and project.
- Amber at the warning level and red over budget, with a sentence on what to do; the owner gets an email and a phone message once per level.
- The person logging sees "Close to budget (86%)" on their timesheet row without seeing money.
- Rates kept private to finance; others see costs, never rates.
- One press turns billable hours into a draft invoice, lined by job and person; deleting the draft frees the hours.
