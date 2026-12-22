# ADR-0035: Acceptance rehearsals and query budgets for every new module

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Phase 4 (Sprints 18–20) built an acceptance workspace for Gatsheni, walkthrough scripts, and an automated rehearsal of each script. The rehearsal found real problems before any person did: a double approval (ADR-0034), a list that slowed down as requests grew, and a phone screen making the same call once per job. Phase 5 adds six business modules in six sprints. Without a habit, these problems would come back module by module.

## Decision

- **Rehearsal:** each new module adds its main scenario to the acceptance workspace (`uwh:acceptance-workspace`, through the real API) and to `RehearsalTest`. The walkthrough scripts grow with them.
- **Query budgets:** each new list or detail screen joins the "as work grows" query budget test in the same pull request. Published contracts used by lists offer batch lookups (for example `Jobs::findMany`, `InboxRouting::briefs`).
- **Phone in the same sprint** for anything field staff use.
- **Feedback first:** each sprint starts from the idea board's top votes and open issues.
- Both checks are in the [definition of done](../delivery/definition-of-done.md).

## Consequences

- A little more work per sprint. In return, staging can always be rebuilt and walked end to end, and the pilot (Sprints 48–50) starts from a known-good journey.
- The rehearsal is slower than unit tests (seconds, not milliseconds), so it stays to one main scenario per module.
