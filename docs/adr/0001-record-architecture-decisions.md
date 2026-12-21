# ADR-0001: Record architecture decisions

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

We need a lasting record of significant technical decisions, why they were made and what alternatives were considered, so that a growing team (and AI assistants) can understand and respect them.

## Decision

Use Architecture Decision Records (ADRs) in `docs/adr`, numbered sequentially, using this template: context, decision, alternatives, consequences. An ADR is never edited after acceptance except to change its status; a new ADR supersedes it.

## Alternatives considered

- Option: wiki pages. Rejected: drift from code, not reviewed in pull requests.
- Option: no formal record. Rejected: decisions get re-litigated.

## Consequences

- Every significant decision is reviewed in a pull request.
- `CLAUDE.md` points AI assistants to these records.
