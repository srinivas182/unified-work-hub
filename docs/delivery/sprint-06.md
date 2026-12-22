# Sprint 6: HQ console and first live cell

- **Weeks:** 11–12
- **Goal:** Give HQ control and switch on production.
- **Status:** Engineering complete, awaiting review. Applying production needs the DigitalOcean account (HQ approval).
- **Done when:** HQ console working; first production cell live and monitored. Milestone M1.

Decisions: [ADR-0021](../adr/0021-hq-console-packages-and-production-cell.md). Competitor review: [sprint-06-hq](competitor-reviews/sprint-06-hq.md). Operations: [production](../operations/production.md), [backups](../operations/backups.md), [load test baseline](../operations/load-test-baseline.md).

## Sub-sprints

| #   | Subject               | Delivered                                                                                                                                                                                                                                                           |
| --- | --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 6.1 | HQ accounts           | `Hq` module on the control plane; staff with compulsory two-step (email, password and code in one step; codes single-use); four fixed roles; append-only HQ audit log; `hq:create-staff`                                                                            |
| 6.2 | Customers             | Directory now carries names, company counts and seat counts (cells report counts only; guests apart); customer list and detail; pause and restore through signed calls to the cell; suspended workspaces answer only their branding (423 otherwise)                 |
| 6.3 | Packages and switches | Versioned packages (immutable once published), exact seats, guests free, multi-company included; subscriptions with monthly amount and over-usage; feature switches (package plus override) pushed to cells; module and template registry skeleton                  |
| 6.4 | Production cell       | App image (FrankenPHP: API plus web app, non-root); Kubernetes base and overlays; Terraform production (`cp-1`, `za-1`, interim `fra1`), brand CDN, backups bucket in `ams3`, alerts and uptime checks; encrypted nightly backups; background health; S3 brand disk |
| 6.5 | Load test and screens | k6 baseline, synthetic workspace command, manual workflow, CI query budgets; HQ web console (sign-in, two-step set-up, customers, packages, registry, HQ audit)                                                                                                     |

## Verified

- **API:** 228 tests, PHPStan level 8, Pint. New tests cover:
  - HQ sign-in (code required and single-use, same answer for unknown accounts), forced two-step set-up, disabled staff, role limits;
  - customers search, package draft, publish and versioning, subscription amounts and over-usage;
  - feature push signed with the cell's key, overrides and reset;
  - pause and restore, cell unreachable changes nothing, append-only HQ log, usage only from the hosting cell;
  - in the cell: pause leaves only branding, signed calls only, feature switches per workspace, seat counting (people once, guests free);
  - background health, schedules, the S3 disk, query budgets.
- **Web:** 25 tests (HQ sign-in, set-up redirect, role-limited customer page). **Mobile:** 16. Turbo tasks green.
- **CI** now also validates the production Terraform, builds every Kubernetes overlay, and builds and smoke-tests the app and backup images.

## Waiting on HQ (not engineering)

- DigitalOcean token as a secret, and `terraform apply` for staging and production.
- Alert email addresses; the age key pair for backups (HQ keeps the private key offline).
- The first real load test on staging.

## Carried forward

- **Sprint 7:** jobs adopt guest sharing (from Sprint 5).
- **Sprint 17:** central logs, traces and dashboards.
- **Commercial sprints:** invoicing from subscriptions.
- **Before Sprint 48:** POPIA safeguards or a South African region.
