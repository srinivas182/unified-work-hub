# ADR-0013: Sign-in accounts live in each cell

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

A person has one login and can belong to several companies and groups (domain model). Groups live in cells (ADR-0002), and a person's groups can sit in different cells. Identity has to work when the control plane is down, keep personal data close to the customer's data (POPIA), and must not become a single point of failure.

## Decision

- **Users, passwords, two-step secrets, passkeys and sessions live in the cell** that hosts the group, in an `Identity` module. A person who belongs to groups in two cells has an account in each.
- The control plane keeps a **workspace finder**: a keyed hash (HMAC-SHA-256, key held only by the control plane) of each normalised email address and cell number, mapped to the groups and web addresses where that person has an account. No names, no plain addresses.
- "Find my workspace" on the shared sign-in page hashes what the person types, looks it up, and emails or messages the links. It never reveals on screen which workspaces exist.
- Linking accounts across cells (one password for both) is deferred until a customer needs it. The design allows adding a cross-cell sign-in broker later without moving data.

## Alternatives considered

- **One central identity service.** One login everywhere, but a single point of failure for every cell, everyone's personal data in one place, and cross-border transfer questions once cells exist outside South Africa. Rejected for now.
- **Identity per company.** Contradicts "one login across companies in a group". Rejected.

## Consequences

- Sign-in works even when the control plane is unavailable.
- A person in groups on two cells signs in to each separately until account linking is built. This is rare at launch: groups are placed in one cell, and most people belong to one group.
- Moving a group to another cell (Sprint 47) moves its people's accounts with it; people shared with another group on the old cell keep both.
