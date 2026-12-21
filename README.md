# Unified Work Hub

**One place to run every company, team and job — set up by you, in a day.**

Unified Work Hub is a multi-tenant SaaS platform that brings WhatsApp, email, chat, jobs, calendars, approvals, escalation and business modules (CRM, invoicing, accounting, payroll and more) into one connected workspace, for a single company or a group of companies. Built in South Africa, for Africa.

## Status

**Phase 1 — Sprint 4 (Groups, companies and branding).** Each company has its own logo, colours, wording and web address (including its own domain with automatic HTTPS), a branded sign-in page, and a switcher for people in several companies. See [Sprint 4](docs/delivery/sprint-04.md). Plan: all 47 build sprints, then the pilot (Sprints 48–50) and public launch (Sprints 51–52).

| | |
|---|---|
| Current sprint | [Sprint 2](docs/delivery/sprint-02.md) (previous: [Sprint 1](docs/delivery/sprint-01.md)) |
| Full plan | [Sprint plan](docs/delivery/sprint-plan.md) (47 sprints to v1.0) |
| Pilot | Gatsheni Holdings, Ekasi iT Solutions, Julocode |

## Documentation

| Area | Start here |
|---|---|
| Product | [Vision](docs/product/vision.md) · [Project overview (PDF)](docs/product/) · [Previews](docs/assets/previews/) |
| Architecture | [Overview](docs/architecture/overview.md) · [Domain model](docs/architecture/domain-model.md) · [Tenancy and isolation](docs/architecture/tenancy-and-isolation.md) |
| Decisions | [Architecture decision records](docs/adr/README.md) |
| Security | [Threat model](docs/security/threat-model.md) · [POPIA](docs/security/popia.md) |
| UX | [Principles](docs/ux/principles.md) |
| Delivery | [Sprint plan](docs/delivery/sprint-plan.md) · [Definition of done](docs/delivery/definition-of-done.md) · [Contributing](CONTRIBUTING.md) |

## Getting started

```bash
nvm use                 # Node 22
corepack enable         # pnpm
pnpm install
docker compose up -d    # PostgreSQL, Valkey, Mailpit
pnpm turbo run build typecheck lint test
pnpm --filter @uwh/web dev        # web app on http://localhost:5173
pnpm --filter @uwh/mobile start   # Expo dev server

cd apps/api && composer setup && composer dev   # API on http://localhost:8000 (PHP 8.3+)
```

Open http://app.uwh.localhost:5173 to sign up. Each workspace then lives at `http://<slug>.uwh.localhost:5173`, and emails land in Mailpit (http://localhost:8025).

API details: [apps/api/README.md](apps/api/README.md).

## Repository structure

```
apps/
  api/        Laravel API (API-only, modular monolith)
  web/        React + TypeScript web app
  mobile/     React Native (Expo) app
  edge/       Cloudflare Worker: routes web addresses to cells
  site/       Marketing website
packages/     Shared: api-client, types, validation, design-tokens, i18n, workflow-core
infra/        Terraform and Kubernetes (cells and control plane)
docs/         Product, architecture, ADRs, security, UX, delivery
```

See [ADR-0005](docs/adr/0005-monorepo-structure.md).

## Technology

Laravel (Octane, Horizon, Reverb) · PostgreSQL with row-level security · Redis · React + TypeScript · React Native + Expo · pnpm + Turborepo · Kubernetes + Terraform · cell-based architecture hosted in South Africa.

---

Proprietary and confidential. All rights reserved.
