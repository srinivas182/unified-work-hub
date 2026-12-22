# ADR-0021: HQ console, packages and the first production cell

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 6 gives our own team (HQ) control of customers, packages and feature switches, and prepares production. The control plane already holds the directory of groups, cells and web addresses (ADR-0013, ADR-0015) and never holds customer business data.

The competitor review ([sprint-06-hq](../delivery/competitor-reviews/sprint-06-hq.md)) found pricing models that frustrate small and growing businesses:

- **monday.com:** seat buckets, with a 3-seat minimum and steps of 5;
- **Zoho One:** "license every employee" or pay more than double;
- **Bitrix24:** flat tiers with user caps;
- **Odoo:** a second company or customisation moves you to a dearer plan. Its free portal users for clients and suppliers are a good model.

## Decision

**HQ module (control plane only)**

- **Staff accounts:** HQ staff (`hq_staff`) are separate from customer accounts, have their own session guard (`hq`), and have no public sign-up. The first owner is created with `php artisan hq:create-staff`.
- **Sign-in:** email, password and an authenticator code in one step. Each code works once. New staff can reach only two-step set-up until it is on.
- **Roles:** four fixed roles:
  - owner: everything;
  - admin: everything except managing staff;
  - support: customers, pause, features, audit;
  - finance: customers, packages, subscriptions, audit.
- **HQ audit log:** `hq_audit_events` is append-only, enforced by a trigger and revoked privileges.

**Customers**

- HQ sees what the control plane knows: name, slug, cell, addresses, number of companies, and seat counts.
- **Seat counts:**
  - cells report them (`ReportUsage`), counts only, no names;
  - a person counts once however many companies they are in;
  - guests are counted apart and are free;
  - people waiting for approval don't count.
- **Pause and restore** go to the hosting cell through a signed call (`CellClient`: key id `control-plane`, the cell's own key).
- **When paused:**
  - the cell marks the group `suspended`;
  - every request answers 423, except the public branding endpoint, so the sign-in page can explain;
  - it is recorded in the customer's own audit log as "Unified Work Hub support".
- If the cell can't be reached, nothing changes.

**Packages and subscriptions**

- **Prices:** per paid seat per month, in integer minor units, ZAR by default. Exact seat counts with a configurable minimum, and no buckets.
- **Always included:** guests are free and multi-company is included in every package. Core modules are always included.
- **Versioning:** packages are versioned. A published version is immutable, so customers keep exactly what they bought; changes go into a new draft version. Publishing marks the previous version `superseded`: it is no longer offered, but existing subscriptions keep it.
- **Subscriptions:** a subscription is a package plus seats plus status (trial, active, cancelled). The monthly amount is `seats × price` (guests free), and "over by N" flags usage above paid seats. Invoicing and payment arrive with the commercial sprints.

**Feature switches**

- Effective value per customer:
  - an HQ override (on or off) if there is one;
  - otherwise on if the package includes the feature;
  - otherwise the default (off).
- Changes are pushed to the cell (Pennant, group scope) at once.
- Flags the cell doesn't know yet are ignored, so HQ can be newer than a cell during a rollout.

**Registry (skeleton)**

- Modules are listed from their manifests.
- Templates (industry packs, workflows, forms, reports) are registered by key and kind, with the modules they need. Their contents arrive with the industry sprints.

**Production cell**

- **One container image per release** (`infra/docker/app`): FrankenPHP serving the API and the built web app on one address, as a non-root user. The process is chosen at run time: web, `queue:work`, `schedule:work`, or migrations as the owner role.
- **Kubernetes (Kustomize)** with overlays for staging, `production-cell-za-1` and `production-control-plane`:
  - web pods autoscale from 2 to 10;
  - workers autoscale from 2 to 6;
  - one scheduler;
  - rolling updates with no unavailable pods;
  - non-root, seccomp and no privilege escalation.
- **Terraform `environments/production`:** control plane `cp-1` and cell `za-1`.
  - The region is interim, `fra1`, per ADR-0010, since DigitalOcean has no African region.
  - High-availability Kubernetes, PostgreSQL with a standby, Valkey, private files bucket, public brand bucket behind a CDN, and a backups bucket in `ams3`.
- **Backups:**
  - provider daily backups and point-in-time recovery;
  - plus a nightly `pg_dump`, encrypted with `age` to an HQ-held public key, kept 35 days in another region;
  - a monthly restore test ([backups](../operations/backups.md)).
- **Monitoring:**
  - node CPU, memory and disk alerts;
  - outside uptime checks on `/api/v1/health` (down, and slower than 1.5 s);
  - `/api/v1/health/background` (scheduler heartbeat, queue backlog), which alerts without taking pods out of the load balancer.
- **Targets during the pilot:**
  - 99.9% monthly availability;
  - p95 under 500 ms for reads and under 1% errors;
  - recovery point at most 5 minutes (point-in-time recovery);
  - recovery time at most 4 hours per cell.

**Load testing**

- `tests/load/workspace.js` (k6) against a synthetic workspace (`php artisan uwh:load-test-workspace`, `.invalid` addresses, refused on production), run by a manual workflow.
- In CI, a query budget holds the busiest screens flat as data grows.

## Consequences

- **Applying production needs a person:** HQ approval, a DigitalOcean token kept as a secret, and the POPIA safeguards before any real personal information (ADR-0010; pilot in Sprint 48). Until then the production cell can stay unapplied or switched off to save cost.
- **HQ endpoints aren't in the workspace OpenAPI client** because they exist only on the control plane. The web console uses a small typed wrapper.
- **Usage counts are eventually consistent:** reported within a minute of membership changes, and visible in HQ with their report time.
- **Group status is owned by the cell.** The control plane records it optimistically, and the directory sync confirms it.
