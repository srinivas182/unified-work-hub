# ADR-0056: Live cost against budget and billable hours to invoices

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 24C

## Context

24A gave projects and 24B gave hours. Owners need to know, while a job is running, whether it will make money: labour plus purchases against a budget, with a warning before it's too late, and billable hours turned into an invoice without retyping. Leaders (Simpro, ServiceTitan, Housecall Pro, Xero Projects, Harvest) show budget against actual and alert on hours, but costing often lives in accounting after the fact, alerts cover hours or fees but not purchases still on order, and billing hours is a separate step in another tool.

## Decision

1. **Rates** (`time_rates`): an hourly cost rate and bill rate per person, with a company default. Only `time.rates.manage` (sensitive, finance and owners by default) sees or sets them; the audit log records that rates changed, not the amounts. **Each entry keeps the rates it was logged at** (`cost_rate_minor`, `bill_rate_minor`), so a raise doesn't rewrite past jobs.
2. **Budgets** (`time_job_budgets`): rand and/or hours on any job, with a warning level (70–90%). A project's cost includes its jobs (24A); a job without its own budget shows its project's.
3. **Cost** = labour (minutes × the entry's cost rate) + purchases **spent** (confirmed supplier invoices on the job's orders, excluding VAT) — and **forecast** adds what's **still on order** (sent orders not yet invoiced). Purchasing publishes `JobPurchases` for this; Time never reads purchasing tables.
4. **Health** uses the forecast: amber at the warning level, red over 100% (money or hours). Crossing a level notifies the job's owner and whoever set the budget once per level (email and push); dropping back resets it. Checks run when time is saved and when a supplier invoice is confirmed (`SupplierInvoiceConfirmed`).
5. **People logging time see health, not money:** the timesheet row says "Close to budget (86%)" or "Over budget: check with your supervisor". Money and budgets need `time.cost.view`.
6. **Billable hours to invoice:** one press puts the job's (and its project jobs') billable, not-yet-invoiced, stopped entries on a **draft** invoice through `Billing\Contracts\InvoiceDrafts`, one line per job, person and rate ("EKA-45 Run cabling · Thabo · 5h 30m", hours × bill rate). Entries are marked with the invoice; they can't be changed while on it. Deleting the draft (`InvoiceDeleted`) frees them. Missing bill rates are named before anything is created. A person checks and sends the invoice as usual.

## Consequences

- Cost is live and needs no import from accounting; accounting (Sprint 31+) will take approved costs and issued invoices.
- Overheads and materials from stock aren't in job cost yet; subcontractor invoices count when they come through purchasing.
- Fixed-price and retainer billing are out of scope here (quotes and invoices already cover fixed prices).
