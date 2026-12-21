# ADR-0004: PostgreSQL shared schema with row-level security

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

Within a cell, thousands of groups share infrastructure. A single coding mistake must not expose one group's or company's data to another. Custom fields per company must be queryable.

## Decision

- **PostgreSQL** as the primary database.
- **Shared schema** per cell; every tenant table has `group_id` (and `company_id` where applicable).
- **Row-level security** on every tenant table, driven by settings `app.group_id`, `app.company_ids`, `app.user_id` (session-level; see [ADR-0017](0017-tenant-context-session-settings.md), which amends the original transaction-local design). The application DB role cannot bypass RLS.
- Application-level global scopes as the first layer; RLS as the safety net.
- **UUID v7** primary keys.
- **JSONB** for custom fields, validated against field definitions, with indexes on frequently filtered paths.
- Sensitive fields encrypted with a per-group data key (envelope encryption via the cloud KMS).
- Object storage paths prefixed by group and company; files served via signed URLs only.

## Alternatives considered

- Database per tenant. Rejected: unmanageable at 100k tenants; migrations and pooling become the bottleneck. (Enterprise gets this effect via a dedicated cell.)
- Schema per tenant. Rejected: catalogue bloat and slow migrations at thousands of schemas per cell.
- Application scoping only. Rejected: one missed scope = data leak.

## Consequences

- Every tenant model needs RLS policies and a cross-tenant test.
- Connection handling must set and clear tenant context per request and per queued job (ADR-0017).
- Reporting across groups happens only in the control plane's anonymised telemetry.
