# Competitor review: HQ console, packages and running production

**Sprint:** 6 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one sub-sprint per subject (see `sprint-06.md`). Based on vendors' pricing and help pages, not hands-on trials.

## 6.1 Staff console and access

|              | What they do                                                                                     | Gap we can close                                                                                                                                                                                                         |
| ------------ | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **All four** | Vendor-side admin consoles aren't public. Customers see an admin panel inside their own account. | Our HQ console is separate from customer accounts, has compulsory two-step sign-in, fixed least-privilege roles, and an append-only HQ audit log. Customers also see HQ actions (pause, restore) in their own audit log. |

## 6.2 Customers and seats

|                | What they do                                                                                                                                      | Gap we can close                                                                |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| **monday.com** | Seats sold in buckets: at least 3, then multiples of 5. A team of 6 pays for 10. Viewers are free.                                                | Exact seat counts; guests free.                                                 |
| **Zoho One**   | "All employee" pricing requires a licence for every employee. "Flexible user" lets you license only some, at more than double the price per user. | One fair per-seat price; people who only need guest access are free.            |
| **Bitrix24**   | A flat price per organisation with a user cap (for example 5, 50 or 100 users).                                                                   | Pay for the seats you use; HQ sees "over by N" rather than forcing a tier jump. |
| **Odoo**       | Per user with all apps. Portal users (clients, suppliers) are free. Adding a second company or Studio moves you to the Custom plan.               | Multi-company on every package: groups of companies are our core customer.      |

**What we did:**

- Seat counts come from the cells: counts only, each person once, guests apart.
- The customer list shows packages, monthly amounts and over-usage.
- HQ can pause and restore a workspace, with a reason, recorded on both sides.

## 6.3 Packages and feature switches

|                           | What they do                                              | Gap we can close                                                                                                     |
| ------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| **Odoo**                  | Moved from per-app pricing to one price for all apps.     | Packages are data: modules plus features plus price. Published versions never change, so customers keep their terms. |
| **monday.com / Bitrix24** | Features gated by tier; changing tier changes everything. | Per-customer feature overrides (on or off) without changing their package, e.g. early access for a pilot customer.   |

**What we did:**

- Versioned packages (draft, published, superseded, retired).
- Subscriptions with exact seats.
- Feature switches as package plus override, pushed to the cell at once.
- Module and template registry skeleton.

## 6.4 Running production

|              | What they do                                                                     | Gap we can close                                                                                            |
| ------------ | -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| **Odoo**     | Says it keeps incremental daily backups on two continents, with 24/7 monitoring. | Provider point-in-time recovery plus our own encrypted copy in a second region, and a monthly restore test. |
| **Bitrix24** | Top plan lists a 30-day backup period and a 99.95% uptime guarantee.             | Pilot target of 99.9% with outside uptime checks; background-job health checked separately.                 |

**What we did:**

- One container image per release.
- Kubernetes manifests.
- Terraform for the control plane and cell za-1.
- Backups, alerts and uptime checks.

## 6.5 Performance

**What we did:**

- A k6 baseline script and a synthetic workspace command.
- A query budget in CI so the busiest screens stay flat as data grows.

## Recommendations carried forward

- **Sprint 17 (observability):** central logs, traces and dashboards; error budget against the 99.9% target.
- **Commercial sprints:** invoices from subscriptions (ZAR, VAT), payment collection, and self-service seat changes with pro-rating.
- **Before pilot (Sprint 48):** move to a South African region or put the POPIA cross-border safeguards in place (ADR-0010). Run the first real load test on staging and record it.
