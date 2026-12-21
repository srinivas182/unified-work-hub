# ADR-0017: Tenant context in session-level database settings

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner (Sprint 2 review)
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect
- **Amends:** ADR-0004 (the "transaction-local settings" bullet)

## Context

ADR-0004 said row-level security would read **transaction-local** settings (`SET LOCAL`). Building it in Sprint 2 showed that Laravel does not wrap every request in a transaction, so transaction-local settings would have no effect for most statements.

## Decision

- The tenant context (`app.group_id`, `app.company_ids`, `app.user_id`) is set at **session level** with parameterised `set_config(..., false)`.
- It is cleared **before and after** every request and every queued job, so long-lived workers (Octane, queue workers) never carry one tenant's context into another's work.
- Policies wrap the setting in `NULLIF(..., '')`, so a cleared context returns no rows instead of an error.

## Consequences

- Any connection pooler in front of PostgreSQL must run in **session mode**. Transaction mode would hand one request's settings to another.
- Tests prove the behaviour on every CI run (`tests/Feature/Tenancy`).
