# Tenancy and isolation

> Status: **Proposed** (Sprint 1). See [ADR-0002](../adr/0002-cell-based-architecture.md) and [ADR-0004](../adr/0004-postgresql-shared-schema-with-rls.md).

## Model

| Level              | Isolation mechanism                                                                                                                                                                                                                                    |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Cell**           | Separate infrastructure: database cluster, cache, queues, storage, compute. A failure or breach in one cell cannot reach another.                                                                                                                      |
| **Group (tenant)** | Shared schema inside a cell. Every row carries `group_id`. Enforced by the application **and** PostgreSQL row-level security (RLS). Separate encryption key per group for sensitive fields. Separate storage prefix. Per-group rate limits and quotas. |
| **Company**        | `company_id` on company-owned rows. Enforced by authorisation policies and RLS. Cross-company access only through work orders or group-shared parties.                                                                                                 |
| **Enterprise**     | A dedicated cell with a single group. Same code, same release process.                                                                                                                                                                                 |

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
    API->>DB: set_config app.group_id, app.company_ids, app.user_id (session)
    API->>DB: SELECT ... FROM jobs (RLS filters rows)
    DB-->>API: Only permitted rows
    API-->>B: 200 OK
```

## Enforcement layers

1. **Edge** resolves the host to a group and cell, and signs the tenant context it forwards.
2. **Middleware** verifies the signature, authenticates the user, and loads the active membership. It rejects any request where the user has no membership in the target company.
3. **Application scoping**: a global query scope adds `group_id` (and `company_id` where relevant) to every Eloquent query on tenant models. Writes set these columns automatically.
4. **Authorisation policies** check permissions (`work.job.update`) and record-level rules (own job, own team, guest's own job).
5. **PostgreSQL RLS** on every tenant table, reading the session settings `app.group_id`, `app.company_ids` and `app.user_id` (plus `app.guest_company_ids` and `app.grant_ids` for guests on shareable tables, `Rls::guestAware()`, ADR-0020). The application database role has `NOBYPASSRLS`. Even a missing scope in code cannot return another group's rows.
6. **Tests**: every tenant model has an automated cross-tenant test (user in group A cannot read, update or list group B data via API).

### Example RLS policy

```sql
ALTER TABLE jobs ENABLE ROW LEVEL SECURITY;
ALTER TABLE jobs FORCE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation ON jobs
  USING (group_id = (SELECT NULLIF(current_setting('app.group_id', true), '')::uuid))
  WITH CHECK (group_id = (SELECT NULLIF(current_setting('app.group_id', true), '')::uuid));

CREATE POLICY company_isolation ON jobs AS RESTRICTIVE
  USING (company_id = ANY ((SELECT string_to_array(NULLIF(current_setting('app.company_ids', true), ''), ',')::uuid[])::uuid[]))
  WITH CHECK (company_id = ANY ((SELECT string_to_array(NULLIF(current_setting('app.company_ids', true), ''), ',')::uuid[])::uuid[]));
```

**Read once per query (Sprint 39C, [ADR-0111](../adr/0111-finance-performance-and-sign-off.md)):** the settings sit in scalar sub-selects, which PostgreSQL evaluates once per query (an InitPlan) rather than once per row. They allow exactly the same rows. The outer `::uuid[]` keeps `= ANY (...)` an array match, not a sub-query match. Existing policies were rewritten by `RlsPolicyRewrite`, and a test fails if any policy still reads a setting per row.

Migrations don't write this SQL by hand: they call `Rls::enable('jobs', companyScoped: true)` (`apps/api/app/Support/Tenancy/Rls.php`).

`current_setting(..., true)` returns NULL when the setting was never set, and `NULLIF(..., '')` turns a cleared setting into NULL too, so a request without context sees **no rows** instead of failing. Verified in Sprint 2 by the API test suite, running as `uwh_app`, on every CI run.

### How the context reaches PostgreSQL

`TenantContextManager` sets the three settings with parameterised `set_config(..., false)` calls, so they last for the database session rather than one transaction. Laravel does not wrap every request in a transaction, so transaction-local settings (`SET LOCAL`) would have no effect for most statements. To make session settings safe on long-lived workers (Octane, queue workers), the context is cleared **before and after** every request (`ClearTenantContext` middleware) and every queued job.

Consequence: a connection pooler in front of PostgreSQL (for example DigitalOcean's PgBouncer pools) must run in **session** mode. Transaction mode would hand one request's settings to another request.

### Tables that are not tenant-owned

A few cell tables exist before any tenant is known, or belong to a person rather than a group. They are not under row-level security. Only their owning module may use them, and architecture tests enforce this (`tests/Arch`).

| Table                                                                                                                                    | Owner        | Why it isn't tenant-owned                                                                                                           |
| ---------------------------------------------------------------------------------------------------------------------------------------- | ------------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| `users`                                                                                                                                  | Identity     | One person can belong to several groups in a cell. Lists of people always go through `memberships` (tenant-owned)                   |
| `personal_access_tokens`, `refresh_tokens`, `known_devices`, `sign_in_handoffs`, `passkeys`, `password_reset_tokens`, `sign_up_requests` | Identity     | Belong to a person, or exist before the group does                                                                                  |
| `domains`                                                                                                                                | Organisation | Routing: read to find the tenant. Every query in a request filters by the current group explicitly; only `active` addresses resolve |
| `features`                                                                                                                               | Platform     | Feature flags, scoped by group id in the flag store                                                                                 |

Sessions and mobile tokens are bound to the group they were created for. A session cookie only works on the web address it came from, and a mobile token carries a `group:<id>` ability that the `member` middleware checks.

## Isolating a group quickly

| Action               | Effect                                                                                        | Who                            |
| -------------------- | --------------------------------------------------------------------------------------------- | ------------------------------ |
| **Quarantine**       | Read-only; outbound messages paused; strict rate limit; HQ alerted                            | HQ (one step, audited)         |
| **Suspend**          | Sign-in blocked; data retained                                                                | HQ / billing                   |
| **Move to own cell** | Data copied to a new or dedicated cell, routing switched, old data removed after verification | HQ (migration tool, Sprint 47) |

## Background jobs and events

- Every queued job carries `group_id` and `company_id`. The worker clears any context before and after each job, and a tenant-aware job re-establishes its own context before running (job middleware arrives in Sprint 6).
- Domain events include tenant identifiers. Listeners never cross tenants.

## Files

- Path: `{cell}/{group_id}/{company_id}/{module}/{uuid}`.
- Served only through short-lived signed URLs after an authorisation check.
- Uploads scanned for malware; type and size validated.

## Search

- Each document is indexed with `group_id` and `company_id`. Every search query applies a mandatory filter on both. This is enforced in a single search service, never in callers.
