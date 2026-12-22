# Architecture overview

> Status: **Accepted** (Sprint 1, approved 2026-12-21). Approved decisions are recorded as ADRs in [`docs/adr`](../adr/README.md).

Unified Work Hub is a multi-tenant SaaS platform that unifies email, WhatsApp, chat, jobs, calendars, approvals, escalation and business modules (including accounting and payroll) for single companies and groups of companies. It launches in South Africa and expands across Africa.

This document is the entry point to the architecture. Each section links to the decision record or design document that holds the detail.

## Goals that shape the architecture

| Goal                                                | Architectural consequence                                                                                                                 |
| --------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Serve ~100,000 business groups                      | Cell-based deployment that scales horizontally by adding cells ([ADR-0002](../adr/0002-cell-based-architecture.md))                       |
| No downtime                                         | Rolling, cell-by-cell releases; backward-compatible migrations; feature flags ([ADR-0012](../adr/0012-zero-downtime-release-strategy.md)) |
| Strict data separation between groups and companies | Tenant scoping in the application **and** PostgreSQL row-level security ([ADR-0004](../adr/0004-postgresql-shared-schema-with-rls.md))    |
| Enterprise isolation                                | An enterprise customer is a dedicated cell running the same code ([ADR-0002](../adr/0002-cell-based-architecture.md))                     |
| Owners customise without developers                 | Workflows, forms, fields and industry packs are **data**, not code ([ADR-0008](../adr/0008-workflows-and-industry-packs-as-data.md))      |
| New modules reach everyone easily                   | Modules are plug-ins with a manifest, communicating through domain events ([ADR-0003](../adr/0003-modular-monolith-laravel-api.md))       |
| One API for web, mobile and partners                | Laravel is API-only; web and mobile are separate clients ([ADR-0003](../adr/0003-modular-monolith-laravel-api.md))                        |
| Data stays in-country (POPIA)                       | Cells are placed per country/region ([POPIA](../security/popia.md))                                                                       |

## System context

```mermaid
flowchart TB
    subgraph Users
        O[Group and company owners]
        S[Staff and supervisors]
        G[Clients and suppliers<br/>free guests]
        HQ[HQ platform team]
    end
    subgraph External
        WA[WhatsApp Business Platform]
        MAIL[Microsoft 365 / Google Workspace]
        PAY[Payment providers<br/>Paystack, PayFast, Ozow, Peach]
        ACC[Accounting and payroll<br/>Sage, Xero, QuickBooks, SimplePay]
        AI[AI model provider]
    end
    UWH[Unified Work Hub]
    O & S & G --> UWH
    HQ --> UWH
    UWH <--> WA
    UWH <--> MAIL
    UWH <--> PAY
    UWH <--> ACC
    UWH --> AI
```

## Deployment topology: control plane and cells

```mermaid
flowchart TB
    U[Users, custom domains,<br/>WhatsApp webhooks] --> EDGE
    EDGE[Edge<br/>DDoS protection, WAF, TLS for custom domains,<br/>cell lookup] --> C1 & C2 & CN & CE
    CP[Control plane - global<br/>tenant directory, packages and billing,<br/>module and template registry, feature flags,<br/>release orchestration, telemetry, feedback hub]
    CP -. provisions, releases, routes .-> C1 & C2 & CN & CE
    EDGE -. resolves host to cell .-> CP
    C1[Cell 1<br/>internal and canary]
    C2[Cell 2<br/>~3,000 groups]
    CN[Cell N<br/>per country/region]
    CE[Enterprise cell<br/>single tenant]
```

**Inside every cell:** Laravel API pods (Octane), queue workers (Horizon), WebSocket server (Reverb), PostgreSQL primary and replica, Redis, a search engine, object storage (per-group prefixes), spread across availability zones.

**Control plane responsibilities:**

- Tenant directory: group → cell mapping, custom domains, status (active, trial, quarantined).
- Packages, entitlements, subscriptions, WhatsApp credit wallets.
- Module and industry-template registry with versions.
- Feature flags (global, per package, per group).
- Release orchestration (cell-by-cell rollout and rollback).
- Telemetry aggregation and the feedback hub (ideas, issues, rewards).

The control plane holds **no customer business data**. If it is unavailable, cells keep serving traffic from cached routing.

## Application architecture inside a cell

A **modular monolith**: one Laravel application per cell, organised into bounded-context modules with explicit boundaries.

```mermaid
flowchart LR
    subgraph Core["Core platform"]
        ID[Identity and access]
        ORG[Organisation<br/>groups, companies, branding]
        INBOX[Inbox and channels]
        WORK[Jobs and tasks]
        WF[Workflow engine]
        APPR[Approvals]
        SLA[Time targets and escalation]
        CAL[Calendar]
        DOCS[Documents]
        NOTIF[Notifications]
        AUDIT[Audit]
    end
    subgraph Modules["Business modules (plug-ins)"]
        CRM[CRM]
        INV[Quotes and invoicing]
        ACCT[Accounting]
        PAYR[Payroll]
        MORE[...]
    end
    BUS((Domain events))
    Core <--> BUS
    Modules <--> BUS
```

Rules:

1. Modules talk to each other through **domain events** and **published service interfaces**, never by reading another module's tables.
2. Controllers are thin. Business logic lives in services and domain classes.
3. Every query is tenant-scoped (see [tenancy and isolation](tenancy-and-isolation.md)).
4. Long-running or external work (sending WhatsApp messages, syncing calendars, escalation timers) runs on queues.

## Technology stack

| Layer                | Choice                                                                                        | Decision                                                     |
| -------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| API                  | Latest Laravel (API only), Octane, Horizon, Reverb, Sanctum                                   | [ADR-0003](../adr/0003-modular-monolith-laravel-api.md)      |
| Database             | PostgreSQL with row-level security, JSONB for custom fields                                   | [ADR-0004](../adr/0004-postgresql-shared-schema-with-rls.md) |
| Cache, queues, locks | Redis                                                                                         | [ADR-0003](../adr/0003-modular-monolith-laravel-api.md)      |
| Search               | A dedicated search engine (choice in Sprint 2)                                                | Open                                                         |
| Files                | S3-compatible object storage, per-group prefixes, encryption at rest                          | [ADR-0004](../adr/0004-postgresql-shared-schema-with-rls.md) |
| Web                  | React + TypeScript (Vite), Tailwind, accessible component library, TanStack Query, React Flow | [ADR-0006](../adr/0006-react-typescript-web-app.md)          |
| Mobile               | React Native + Expo + TypeScript, offline storage, OTA updates                                | [ADR-0007](../adr/0007-react-native-expo-mobile-app.md)      |
| Repository           | Monorepo: pnpm workspaces + Turborepo; Laravel inside `apps/api`                              | [ADR-0005](../adr/0005-monorepo-structure.md)                |
| Runtime              | Containers on Kubernetes; infrastructure as code (Terraform)                                  | [ADR-0002](../adr/0002-cell-based-architecture.md)           |
| Cloud                | DigitalOcean for now (provider-neutral design); final choice later                            | [ADR-0010](../adr/0010-cloud-provider.md)                    |

## Related documents

- [Domain model](domain-model.md)
- [Tenancy and isolation](tenancy-and-isolation.md)
- [Threat model](../security/threat-model.md)
- [POPIA requirements](../security/popia.md)
- [UX principles](../ux/principles.md)
