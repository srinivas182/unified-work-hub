# ADR-0002: Cell-based architecture

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

The platform must serve up to ~100,000 business groups, with high availability, contained failures, in-country data residency, and fully isolated deployments for enterprise customers.

## Decision

Deploy the platform as many independent **cells**. Each cell is a complete stack (API, workers, WebSockets, PostgreSQL primary and replica, Redis, search, object storage) serving a bounded number of groups (initial target ~3,000, to be confirmed by load testing). A global **control plane** holds the tenant directory, packages, module/template registry, feature flags and release orchestration, but no customer business data. The edge resolves each request's host to its cell.

Enterprise customers get a **dedicated cell** with one tenant, running the same code and release process.

Infrastructure is defined as code (Terraform) so a new cell is created automatically and identically. Workloads run as containers on Kubernetes.

## Alternatives considered

- One large shared cluster. Rejected: blast radius is every customer; harder in-country placement; scaling limits arrive suddenly.
- Separate deployment per customer for everyone. Rejected: operationally unaffordable at 100k tenants; slow updates.
- Microservices from day one. Rejected: cells provide scale; microservices add coordination cost for one team.

## Consequences

- Failures and noisy tenants are contained to one cell.
- Growth = add cells; also the path to new countries.
- Requires tooling: cell provisioning, tenant routing, cell-by-cell releases, tenant migration between cells (Sprint 47).
- Cross-cell queries (e.g. HQ analytics) go through the control plane's aggregated telemetry, not direct database access.
