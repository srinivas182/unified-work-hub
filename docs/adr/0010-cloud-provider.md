# ADR-0010: Cloud provider

- **Status:** Accepted (interim)
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

We need hosting for development, staging and the first production cell. The long-term choice (VPS, AWS, Azure or Google Cloud) will be made once the platform is built and real usage and cost data exist. Long-term needs: South African hosting for POPIA and latency, in-country disaster recovery, managed Kubernetes, PostgreSQL, Redis, object storage and KMS, and a path to other African regions.

## Decision

Use **DigitalOcean for now**:

| Need             | DigitalOcean service                                                      |
| ---------------- | ------------------------------------------------------------------------- |
| Containers       | DigitalOcean Kubernetes (DOKS)                                            |
| Database         | Managed PostgreSQL (row-level security supported, as standard PostgreSQL) |
| Cache and queues | Managed Valkey/Redis-compatible database                                  |
| Files            | Spaces (S3-compatible object storage)                                     |
| Images           | Container Registry                                                        |
| Networking       | VPC, Load Balancer, Cloud Firewall                                        |

Region: **Frankfurt (`fra1`)** or **London (`lon1`)** for staging and the first cell (closest to South Africa). Development runs locally with Docker.

To keep the later move cheap, everything stays **provider-neutral**: Kubernetes manifests, Terraform with a provider-specific module per cloud, S3-compatible storage APIs, standard PostgreSQL and Redis protocols, and no DigitalOcean-only application features.

## POPIA consequence

DigitalOcean has **no African datacenter**. Data stored on DigitalOcean is therefore transferred outside South Africa (POPIA section 72). This is acceptable for development and staging with synthetic data. **Before the pilot loads real personal information (Sprint 48; plan changed 2026-12-22)**, one of the following must be in place:

1. A data processing agreement with DigitalOcean and documented safeguards for the destination country (e.g. an EU region, where GDPR provides comparable protection), plus customer agreement in the pilot contract; or
2. A move of the production cell to a provider with a South African region.

This is tracked as a launch-blocking item in [POPIA requirements](../security/popia.md).

## Alternatives considered

- Azure (South Africa North/West), AWS (Cape Town), Google Cloud (Johannesburg): in-country, but higher cost and complexity during build. Revisit before launch.
- VPS hosting: lowest cost; more operational work for managed databases, backups and scaling.

## Consequences

- Fast, low-cost start; simple tooling.
- Re-evaluation required before the pilot with real data and again before public launch.
