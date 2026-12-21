# Tenancy and isolation

> Status: **Proposed** (Sprint 1). See [ADR-0002](../adr/0002-cell-based-architecture.md) and [ADR-0004](../adr/0004-postgresql-shared-schema-with-rls.md).

## Model

| Level | Isolation mechanism |
|---|---|
| **Cell** | Separate infrastructure: database cluster, cache, queues, storage, compute. A failure or breach in one cell cannot reach another. |
| **Group (tenant)** | Shared schema inside a cell. Every row carries `group_id`. Enforced by the application **and** PostgreSQL row-level security (RLS). Separate encryption key per group for sensitive fields. Separate storage prefix. Per-group rate limits and quotas. |
| **Company** | `company_id` on company-owned rows. Enforced by authorisation policies and RLS. Cross-company access only through work orders or group-shared parties. |
| **Enterprise** | A dedicated cell with a single group. Same code, same release process. |

## Request flow

```mermaid
sequenceDiagram
    participant B as Browser / app
    participant E as Edge
    participant CP as Control plane (cached)
    participant API as Cell API
    participant DB as PostgreSQL
    B->>E: GET ekasi.co.za/api/v1/jobs
    E->>CP: Resolve host → group, cell
    CP-->>E: group 01H..., cell za-1
    E->>API: Forward to cell za-1 (signed tenant header)
    API->>API: Authenticate user, load membership for company
    API->>DB: SET LOCAL app.group_id, app.company_ids, app.user_id
    API->>DB: SELECT ... FROM jobs (RLS filters rows)
    DB-->>API: Only permitted rows
    API-->>B: 200 OK
```

## Enforcement layers

1. **Edge** resolves the host to a group and cell, and signs the tenant context it forwards.
2. **Middleware** verifies the signature, authenticates the user, and loads the active membership. It rejects any request where the user has no membership in the target company.
3. **Application scoping**: a global query scope adds `group_id` (and `company_id` where relevant) to every Eloquent query on tenant models. Writes set these columns automatically.
4. **Authorisation policies** check permissions (`work.job.update`) and record-level rules (own job, own team, guest's own job).
5. **PostgreSQL RLS** on every tenant table, using transaction-local settings (`SET LOCAL app.group_id = ...`). The application database role has `NOBYPASSRLS`. Even a missing scope in code cannot return another group's rows.
6. **Tests**: every tenant model has an automated cross-tenant test (user in group A cannot read, update or list group B data via API).

### Example RLS policy

```sql
ALTER TABLE jobs ENABLE ROW LEVEL SECURITY;
ALTER TABLE jobs FORCE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation ON jobs
  USING (group_id = current_setting('app.group_id', true)::uuid)
  WITH CHECK (group_id = current_setting('app.group_id', true)::uuid);

CREATE POLICY company_isolation ON jobs
  AS RESTRICTIVE
  USING (company_id = ANY (string_to_array(current_setting('app.company_ids', true), ',')::uuid[]));
```

`current_setting(..., true)` returns NULL when no tenant context is set, so a request without context sees **no rows** instead of failing. Verified in Sprint 2 against PostgreSQL with the `uwh_app` role (no context → 0 rows; one company → that company's rows; cross-group insert → rejected).

## Isolating a group quickly

| Action | Effect | Who |
|---|---|---|
| **Quarantine** | Read-only; outbound messages paused; strict rate limit; HQ alerted | HQ (one step, audited) |
| **Suspend** | Sign-in blocked; data retained | HQ / billing |
| **Move to own cell** | Data copied to a new or dedicated cell, routing switched, old data removed after verification | HQ (migration tool, Sprint 47) |

## Background jobs and events

- Every queued job carries `group_id` and `company_id`. The worker re-establishes tenant context (including `SET LOCAL`) before running.
- Domain events include tenant identifiers. Listeners never cross tenants.

## Files

- Path: `{cell}/{group_id}/{company_id}/{module}/{uuid}`.
- Served only through short-lived signed URLs after an authorisation check.
- Uploads scanned for malware; type and size validated.

## Search

- Each document is indexed with `group_id` and `company_id`. Every search query applies a mandatory filter on both. This is enforced in a single search service, never in callers.
