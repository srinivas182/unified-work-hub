# ADR-0015: Control plane runs from the same codebase

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

The control plane (ADR-0002) holds the customer directory, packages and billing, the module registry, feature flags and release orchestration. It holds no customer business data. It needs the same quality bar as the cells: tests, static analysis, security scanning, OpenAPI.

## Decision

- The control plane is a **`ControlPlane` module inside `apps/api`**, deployed separately. A deployment setting, `UWH_ROLE`, decides what a deployment runs:
  - `cell` (default) loads every module except `ControlPlane`;
  - `control-plane` loads `Platform` and `ControlPlane` only.
- Module manifests declare `"roles": ["cell"]`, `["control-plane"]` or both.
- The control plane has its own database and its own credentials. It is never reachable with a cell's credentials, and cells reach it only through its internal API (`/internal/v1`, signed requests).
- Control-plane routes live under `/api/v1/control` for HQ staff and `/internal/v1` for cells and the edge.

## Alternatives considered

- **A separate Laravel app (`apps/control-plane`).** Cleaner separation, but duplicates the project setup, CI and shared support code. Rejected for now. The module boundary makes a later split cheap.

## Consequences

- One CI pipeline covers both roles. Tests run each role's routes.
- An architecture test prevents cell modules from depending on `ControlPlane`, and the reverse.
