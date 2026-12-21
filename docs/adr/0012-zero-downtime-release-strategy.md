# ADR-0012: Zero-downtime release strategy

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

Customers must not experience downtime during updates, and customisations must survive every update.

## Decision

- Releases roll out cell by cell: internal cell → pilot cell → 5% → all, with health checks between stages.
- Each cell updates via rolling/blue-green deployment.
- Database migrations follow **expand → migrate → contract** so old and new code run side by side.
- New features ship behind **feature flags** (global, per package, per group).
- Automatic rollback when error rates or latency exceed thresholds.
- Mobile: OTA for small fixes, store releases for native changes.
- Customer customisations are data (ADR-0008), never overwritten by releases.

## Alternatives considered

- Maintenance windows. Rejected: incompatible with goal.

## Consequences

- Migration reviews check backward compatibility.
- Release tooling in the control plane from Sprint 6; full progressive rollout by Sprint 31.
