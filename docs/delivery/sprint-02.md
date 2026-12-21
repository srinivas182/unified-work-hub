# Sprint 2: Repository, pipelines and design system

- **Weeks:** 3–4
- **Goal:** Set up the engine room.
- **Status:** In progress. Everything except the Laravel API is done. The API is blocked until `repo.packagist.org` is allowed in this workspace's network settings.

## Deliverables

| Deliverable | Status | Where |
|---|---|---|
| One repository: api, web, mobile, site and shared packages | Done except `apps/api` (blocked) and `apps/site` (Sprint 30) | root `package.json`, `pnpm-workspace.yaml`, `turbo.json` |
| Automated build, tests and security scans on every change | Done | `.github/workflows/ci.yml`, `.github/workflows/security.yml` |
| Development and staging environments; cell defined as code | Local dev done (Docker Compose); staging cell defined for DigitalOcean (not yet applied) | `docker-compose.yml`, `infra/terraform` |
| Monitoring, logging and error tracking baseline | Health endpoint in the API contract; full monitoring arrives with the first live cell (Sprint 6) | `packages/api-client/openapi.json` |
| Design system v1 (web and mobile) | Done: tokens, per-company theming with automatic contrast, Button, StatusBadge, Card, Field, EmptyState | `packages/design-tokens`, `apps/web/src/components/ui`, `apps/mobile/src/components` |
| API conventions and automatic API client generation | Done: OpenAPI 3.1 contract, typed client, CI freshness check | `packages/api-client` |

## Verified

- Shared packages: 29 tests pass (tokens and contrast, validation incl. SA cell numbers, i18n and company wording, workflow schema and validation, API client).
- Web: types, lint, 6 component tests, production build.
- Mobile: types, lint, 3 tests, web bundle export.
- Database isolation: with PostgreSQL and the `uwh_app` role (no RLS bypass), no tenant context returns 0 rows, one company returns only its rows, and a cross-group insert is rejected.

## Technical decisions made in this sprint

| Decision | Why |
|---|---|
| TypeScript 6.0 across the repo | Version supported by Expo SDK 58; TypeScript 7 is too new for the React Native toolchain |
| React pinned to 19.3.0 repo-wide (pnpm override) | React Native pins React exactly; one copy avoids hook errors in shared code and tests |
| pnpm hoisted node layout | Most reliable layout for Expo/React Native native modules |
| oxlint for web, ESLint 9 (Expo config) for mobile | oxlint is the Vite template default and very fast; Expo's lint config requires ESLint 9 (ESLint 10 breaks the React plugin) |
| PostgreSQL 17, Valkey 8 | Supported by DigitalOcean managed databases and other clouds |
| `current_setting(..., true)` in RLS policies | Missing tenant context returns no rows instead of an error (verified) |

## Remaining for this sprint

1. Laravel API (once Packagist is allowed): API-only Laravel, module loader with manifests, `/api/v1/health`, OpenAPI export (Scramble), Pest, Larastan, Pint, RLS test harness and first cross-tenant test.
2. Competitor review (onboarding and first-day setup).
