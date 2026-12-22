# Sprint 2: Repository, pipelines and design system

- **Weeks:** 3–4
- **Goal:** Set up the engine room.
- **Status:** Engineering complete. The competitor review (onboarding and first-day setup) is the one open item.

## Deliverables

| Deliverable                                                | Status                                                                                                                                                        | Where                                                                                |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| One repository: api, web, mobile, site and shared packages | Done except `apps/site` (Sprint 30)                                                                                                                           | root `package.json`, `pnpm-workspace.yaml`, `turbo.json`                             |
| Automated build, tests and security scans on every change  | Done                                                                                                                                                          | `.github/workflows/ci.yml`, `.github/workflows/security.yml`                         |
| Development and staging environments; cell defined as code | Local dev done (Docker Compose); staging cell defined for DigitalOcean (not yet applied)                                                                      | `docker-compose.yml`, `infra/terraform`                                              |
| Monitoring, logging and error tracking baseline            | `GET /api/v1/health` checks the database and cache and returns 503 when either fails; full monitoring arrives with the first live cell (Sprint 6)             | `apps/api/app/Modules/Platform`                                                      |
| Design system v1 (web and mobile)                          | Done: tokens, per-company theming with automatic contrast, Button, StatusBadge, Card, Field, EmptyState                                                       | `packages/design-tokens`, `apps/web/src/components/ui`, `apps/mobile/src/components` |
| API conventions and automatic API client generation        | Done: OpenAPI 3.1 exported from Laravel (Scramble), typed client generated from it, CI fails if either is stale; errors are RFC 9457 problem details          | `packages/api-client`, `apps/api/config/scramble.php`, `apps/api/app/Support/Http`   |
| Laravel API foundation                                     | Done: Laravel 13 API-only, module loader with `module.json` manifests, tenancy foundation (context, Eloquent scope, RLS helper), security headers, rate limit | `apps/api`                                                                           |

## Verified

- Shared packages: 29 tests pass (tokens and contrast, validation incl. SA cell numbers, i18n and company wording, workflow schema and validation, API client).
- Web: types, lint, 6 component tests, production build.
- Mobile: types, lint, 3 tests, web bundle export.
- API: 35 Pest tests pass against PostgreSQL as `uwh_app` (no RLS bypass), PHPStan level 8 clean, Pint clean, OpenAPI export matches the committed client.
- Database isolation, proved at both layers (Eloquent scope and PostgreSQL alone): no tenant context returns 0 rows; one company sees only its rows; another customer group is never visible, even when asked for directly; writes into another group or another company are rejected by the database; new records are stamped from the context; writing without a context, or with several companies and no company chosen, fails.
- API errors: unknown routes, validation, method not allowed and server errors all return problem details; internal error messages are hidden when debug is off.

## Technical decisions made in this sprint

| Decision                                                                                                  | Why                                                                                                                                                               |
| --------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| TypeScript 6.0 across the repo                                                                            | Version supported by Expo SDK 58; TypeScript 7 is too new for the React Native toolchain                                                                          |
| React pinned to 19.3.0 repo-wide (pnpm override)                                                          | React Native pins React exactly; one copy avoids hook errors in shared code and tests                                                                             |
| pnpm hoisted node layout                                                                                  | Most reliable layout for Expo/React Native native modules                                                                                                         |
| oxlint for web, ESLint 9 (Expo config) for mobile                                                         | oxlint is the Vite template default and very fast; Expo's lint config requires ESLint 9 (ESLint 10 breaks the React plugin)                                       |
| PostgreSQL 17, Valkey 8                                                                                   | Supported by DigitalOcean managed databases and other clouds                                                                                                      |
| `current_setting(..., true)` in RLS policies                                                              | Missing tenant context returns no rows instead of an error (verified)                                                                                             |
| Tenant context in session-level PostgreSQL settings, cleared before and after every request and queue job | Covers every statement in a request; clearing on both ends protects long-lived workers (Octane, queues). Consequence: any connection pooler must use session mode |
| Company-scoped tables get a second, restrictive RLS policy on `company_id`                                | A person who sees only Ekasi cannot read or write Julocode rows, even inside the same group                                                                       |
| Migrations run as `uwh_owner`; requests and tests run as `uwh_app`                                        | The application can never bypass row-level security, and the tests prove it on every run                                                                          |
| Laravel 13, Sanctum, Scramble, Pest 4, Larastan 3 (PHPStan level 8), Pint                                 | Current stable releases; Scramble generates OpenAPI from code so the contract cannot drift                                                                        |
| Octane, Horizon and Reverb deferred                                                                       | Added when there is load to serve (Octane, Sprint 6 cell), queues to watch (Horizon, Sprint 6) and live updates (Reverb, Sprint 8)                                |
| Skeleton `users` table switched to UUID keys; identity itself is Sprint 3                                 | Follows the UUID v7 convention from the start                                                                                                                     |

## Remaining for this sprint

1. Competitor review (onboarding and first-day setup), using `docs/delivery/competitor-review-template.md`.

## Carried into Sprint 3

- Problem details schema in the OpenAPI document (the web/mobile type exists in `@uwh/types` today).
- Decide SPA cookie sign-in versus tokens for web (Sanctum's `/sanctum/csrf-cookie` route is present but unused).
