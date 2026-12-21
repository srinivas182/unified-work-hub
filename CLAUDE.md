# CLAUDE.md — guidance for AI assistants and developers

This file is read by AI coding assistants working in this repository. Humans should follow it too.

## Product in one paragraph

Unified Work Hub is a multi-tenant SaaS platform (South Africa first, then Africa) that unifies WhatsApp, email, chat, jobs, calendars, approvals, escalation and business modules (including built-in accounting and payroll) for single companies and groups of companies. Owners set it up themselves from a description and change workflows by drag-and-drop, chat or voice. See [docs/product/vision.md](docs/product/vision.md).

## Before you change anything

1. Read the relevant docs: [architecture overview](docs/architecture/overview.md), [domain model](docs/architecture/domain-model.md), [tenancy and isolation](docs/architecture/tenancy-and-isolation.md), and the [ADRs](docs/adr/README.md).
2. Respect accepted and proposed ADRs. If a change conflicts with one, stop and propose a new ADR instead of working around it.
3. Check the current sprint in [docs/delivery](docs/delivery/) and stay within its scope.

## Non-negotiable rules

- **Tenant isolation:** every tenant-owned table has `group_id` (and `company_id` where applicable), an application global scope, and a PostgreSQL RLS policy. Every new tenant model or endpoint gets a cross-tenant test. Tenant context uses session-level PostgreSQL settings, so any connection pooler must run in session mode.
- **API-first:** Laravel is API-only (`/api/v1`). Web and mobile use the same API. Update the OpenAPI spec and regenerate `packages/api-client`.
- **Module boundaries:** code lives in `apps/api/app/Modules/{Module}`. Modules interact only via domain events and published interfaces (`Contracts/`). Never query another module's tables, models or services (enforced by `tests/Arch`). Each `module.json` declares its deployment roles (`cell`, `control-plane`; ADR-0015).
- **Thin controllers:** business logic in services/domain classes; validation in form requests; authorisation in policies.
- **Workflows, forms and industry packs are data** (ADR-0008). Don't hard-code customer-specific behaviour.
- **AI drafts, humans approve** (ADR-0011). AI output never takes effect without a permitted person's confirmation.
- **Backward-compatible migrations** (expand → migrate → contract). Feature flags for user-facing changes.
- **Security:** validate input, encode output, parameterised queries only, no secrets in code, signed URLs for files, verify webhook signatures. Answers must never reveal whether an account exists. Internal calls between cells, the control plane and the edge are signed (`RequestSignature`, `EdgeTenantHeader`).
- **POPIA:** collect the minimum personal data; never send customer personal data to AI providers for training; respect retention settings.

## Conventions

- PHP: PSR-12 via Pint (laravel preset), strict types, PHPStan level 8 (Larastan), Pest for tests. Tests run against PostgreSQL as `uwh_app`; tenant tables use `BelongsToTenant` + `Rls::enable()`. API errors are RFC 9457 problem details.
- TypeScript 6.0, strict mode, Prettier. Lint: oxlint (web), ESLint 9 with Expo config (mobile). Tests: Vitest/Testing Library (web, packages), Jest (mobile).
- React is pinned repo-wide to the version Expo requires (pnpm override). Add mobile dependencies with `npx expo install` (use `EXPO_OFFLINE=1` if Expo's API is unreachable).
- IDs: UUID v7. Time: UTC in storage. Money: integer minor units + currency code.
- UI text: plain language (see [UX principles](docs/ux/principles.md)); never "SLA" in the UI, say "time target".
- Commits: Conventional Commits (`feat(work): add job board view`). Branches: `feature/`, `fix/`, `chore/`, `docs/`.

## Definition of done

See [docs/delivery/definition-of-done.md](docs/delivery/definition-of-done.md).
