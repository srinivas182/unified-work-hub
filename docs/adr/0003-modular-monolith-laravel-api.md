# ADR-0003: Modular monolith: Laravel, API-only

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

The team (~9–10 people) must deliver a broad product quickly while keeping modules independent enough to be added, enabled per package, and maintained for years. Web, mobile and partner integrations need one consistent API. The project brief mandates the latest Laravel ecosystem.

## Decision

Build **one Laravel application per cell**, organised as a modular monolith:

- `apps/api/app/Modules/{Module}` per bounded context (Identity, Organisation, Inbox, Work, Workflow, Approvals, TimeTargets, Calendar, Documents, Notifications, Audit, and later CRM, Invoicing, Accounting, Payroll, ...).
- Each module owns its tables, services, events, policies, routes and a **manifest** (permissions, menus, settings, events published/consumed, migrations).
- Modules interact through **domain events** and published service interfaces only.
- Laravel is **API-only** (versioned REST under `/api/v1`, OpenAPI spec generated). No server-rendered app UI.
- Octane for performance, Horizon for queues, Reverb for real-time, Sanctum for SPA/mobile auth tokens.

## Alternatives considered

- Laravel + Inertia (server-driven React pages). Rejected: duplicates endpoints for mobile; weakens API-first.
- Microservices. Rejected for now (see ADR-0002).
- Node.js backend. Rejected: brief mandates Laravel; strong ecosystem for queues, auth, billing.

## Consequences

- Clear module boundaries are enforced by architecture tests (a module cannot import another module's internals).
- The public API for partners is the same API our apps use.
- A module can later be extracted into a service if a real need appears.
