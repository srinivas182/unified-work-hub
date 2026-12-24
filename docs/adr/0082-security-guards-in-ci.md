# ADR-0082: Security checks that run on every change

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 31A

## Context

The half-way security checkpoint (Sprint 31) found isolation holding everywhere, but checks done once decay as modules are added. Leaders (monday.com, HubSpot) run yearly third-party penetration tests and bug bounties; between those, a regression can sit for months.

## Decision

1. **Isolation is tested on every pull request**:
   - a sweep that calls every signed-in endpoint with another customer's real ids, and another company's ids;
   - a database catalogue check: row-level security forced on every table with a group;
   - a fixed search path on SECURITY DEFINER functions.
2. **Exceptions are listed in the tests, each with a reason.** These are tables without row-level security, tables not forced, and public routes. Adding one means changing the list in review.
3. **Every public endpoint that takes input is rate-limited, and every HQ action checks the staff role.** Both are enforced by tests.
4. **An independent penetration test happens before launch and yearly after that.** The internal report (`docs/security/pen-test-2026-12.md`) is its brief.

## Consequences

- The sweep adds about ten seconds to the test run.
- A new endpoint that leaks another tenant's ids fails the build, even if its own tests forgot the cross-tenant case.
