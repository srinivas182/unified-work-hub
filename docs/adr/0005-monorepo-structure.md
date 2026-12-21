# ADR-0005: Monorepo with pnpm workspaces and Turborepo

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

We want one repository with separate web and mobile codebases that share types, validation, the API client, design tokens and workflow logic, and a backend that stays the single source of truth.

## Decision

One repository:

```
apps/api      Laravel API
apps/web      React web app
apps/mobile   React Native (Expo) app
apps/site     Marketing website
packages/api-client     generated from the OpenAPI spec
packages/types          shared domain types
packages/validation     shared form/validation schemas
packages/design-tokens  colours, type, spacing (per-company theming)
packages/i18n           translations
packages/workflow-core  workflow model and helpers shared by builder and app
infra/                  Terraform and Kubernetes manifests
docs/                   architecture, ADRs, delivery
```

JavaScript workspaces are managed with **pnpm** and **Turborepo**. The API uses Composer inside `apps/api`. CI builds and tests only what a change affects.

## Alternatives considered

- Separate repositories per app. Rejected: API/web/mobile drift; harder atomic changes.
- Nx. Viable; Turborepo chosen for simplicity.

## Consequences

- One pull request can change API, web and mobile together.
- The API client is regenerated from the OpenAPI spec in CI; a stale client fails the build.
