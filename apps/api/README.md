# Unified Work Hub API

Laravel 13, API-only, modular monolith. Web (`apps/web`) and mobile (`apps/mobile`) use this API through the generated client in `packages/api-client`.

Read first: [architecture overview](../../docs/architecture/overview.md), [tenancy and isolation](../../docs/architecture/tenancy-and-isolation.md), [ADRs](../../docs/adr/README.md) and the repo [CLAUDE.md](../../CLAUDE.md).

## Run locally

```bash
# From the repo root: PostgreSQL 17, Valkey and Mailpit
docker compose up -d

cd apps/api
composer setup            # install, copy .env, app key, migrate as uwh_owner
composer dev              # http://localhost:8000/api/v1/health
```

Open http://app.uwh.localhost:5173 (the web dev server proxies `/api` here) to sign up. Workspaces live at `http://<slug>.uwh.localhost:5173`.

API docs (local only): http://localhost:8000/docs/api

To run the control plane locally, start a second server with `UWH_ROLE=control-plane` on port 8001 and register the cell: `php artisan uwh:cell:register local-1 --origin=http://localhost:8000` (needs its own database).

## Checks

| Command            | What it does                                                    |
| ------------------ | --------------------------------------------------------------- |
| `composer test`    | Pest tests against PostgreSQL (database `uwh_test`)             |
| `composer lint`    | Pint code style check (`composer format` fixes)                 |
| `composer analyse` | PHPStan level 8 with Larastan                                   |
| `composer openapi` | Export the OpenAPI document to `packages/api-client/openapi.json` |

After changing an endpoint, run `composer openapi`, then `pnpm api-client:generate` from the repo root. CI fails if the committed document is out of date.

Tests need a `uwh_test` database with both roles. With Docker running: `docker compose exec postgres createdb -U uwh_owner uwh_test`, and set `DB_DATABASE=uwh_test` only in the test environment (phpunit.xml already does).

## Layout

```
app/
  Modules/{Module}/        One folder per module: Platform, Organisation, Identity (cell), ControlPlane (control plane)
    module.json            Manifest: key, name, version, permissions, providers
    routes/api.php         Mounted under /api/v1 automatically
    Database/Migrations/   Loaded automatically
    Http/Controllers/      Thin controllers only
    Services/              Business logic
  Support/
    Modules/               Module manifest and registry
    Tenancy/               Tenant context, scope, row-level security helpers
    Http/                  Problem details (RFC 9457), security headers, control plane client
    Security/              Signed internal requests
    Features/              Feature flags (Laravel Pennant, per group)
    Identifiers/           Email and SA cell number parsing
tests/
  Feature/  Unit/  Arch/   Pest suites
  Fixtures/                Test-only migrations and models (tenancy probe)
```

## Rules that matter most

- **Two database roles.** Requests use `uwh_app`, which cannot bypass row-level security. Migrations use `uwh_owner` (`--database=pgsql_owner`). Never point the app at the owner role.
- **Every tenant-owned table:** `group_id` (and `company_id` where it applies), the `BelongsToTenant` trait on the model, `Rls::enable()` in the migration, and a cross-tenant test.
- **Tenant context lives in PostgreSQL session settings.** A connection pooler in front of PostgreSQL must run in session mode, not transaction mode.
- **Errors are problem details** (`application/problem+json`). Throw exceptions; don't build error JSON by hand.
- **Modules talk through events and published interfaces only.** Never query another module's tables.
