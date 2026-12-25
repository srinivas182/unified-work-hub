# ADR-0137: Company, group and HQ assistants

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47B-2
- **Builds on:** ADR-0136 (My Buddy).

## Context

Sprint 47B also asks for a company bot that hands over to another company in the group when the work belongs there, a group bot that answers across companies for people allowed to see them, and a read-mostly HQ bot for our own team.

## Decision

1. **One assistant, three scopes.** In a company it is that company's assistant (its name and voice, its switched-on modules). With no company chosen it is the group's assistant: it sees group-wide actions and passes `company_id` when an action is about one company. People with more than one company choose "Working in" in the chat.
2. **Hand-over.** The system prompt lists the companies the person works in (from their tenant context, never the whole group). If the work belongs to one of them, the model answers `"switch": <company id>`; the assistant checks the id is one of theirs, moves the conversation to that company, says so ("That's Julocode's work, so I've switched to Julocode") and asks again with that company's actions. Any other id is ignored.
3. **The HQ assistant** (`POST /api/v1/hq/buddy`, control plane) answers our staff from six read tools: overview, find customers, one customer, cells and capacity, the status page, and security report counts (only for staff with `security.manage`). It never changes anything; it names or links the HQ page where a change is made, and only links inside HQ are kept. It is stateless: the browser sends the last turns. It uses HQ's own AI key setting.

## Consequences

- No new data or tables: scopes and hand-over reuse ADR-0136's conversations and permissions.
- The HQ assistant can't be talked into changes: it has no tools that change anything.
