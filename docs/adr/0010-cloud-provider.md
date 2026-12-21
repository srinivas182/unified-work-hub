# ADR-0010: Cloud provider

- **Status:** Open
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

We need South African hosting for POPIA and latency, disaster recovery, managed Kubernetes, PostgreSQL, Redis, object storage, KMS, and a path to other African regions.

## Decision

**To be decided in Sprint 2.** Candidates with South African regions: Microsoft Azure (South Africa North and South Africa West, enabling in-country disaster recovery), AWS (Cape Town), Google Cloud (Johannesburg). Evaluation criteria: in-country DR, managed PostgreSQL features (RLS, extensions, PITR), Kubernetes, cost at 1, 10 and 35 cells, African expansion regions, support.

## Alternatives considered

See candidates above.

## Consequences

Infrastructure code is written provider-neutral where practical (Kubernetes, Terraform modules per provider).
