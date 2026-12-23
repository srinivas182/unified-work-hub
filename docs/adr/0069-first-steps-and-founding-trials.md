# ADR-0069: First steps and founding-business trials

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 27C

## Context

Sprint 27's packs are only proven when real firms set up from them and use them. We need to measure "set up in under 15 minutes" and "the pack fits" without asking people to report it, and to collect what's hard while they work. Leaders onboard with checklists (HubSpot, monday.com templates) that tick off when you click through them, not when the work is actually done.

## Decision

1. **Your first steps** on Home for owners and admins: each pack lists its few proving actions as data (`first_steps` in the pack: an audit action, a label and a link). Progress comes from the audit log (`AuditTrail::firsts`), so a step ticks only when the thing really happened, with the minutes since setup. Packs without steps use a default four (set up, first job, invite the team, first invoice). The card disappears when everything's done.
2. **"Something hard or missing? Tell us"** on the card opens the issue form straight away (`/ideas?new=issue`); reports reach HQ's feedback inbox with the company.
3. **A trial kit** (`docs/research/founding-businesses/`): setup with the owner, a scripted first session with target times for each task, day 3, 7 and 14 checks of first steps, a day-14 repeat of the hardest task, a 1–10 ease rating, and a findings log. Every "blocks work" or "slows down" finding is fixed before Sprint 28.

## Consequences

- Setup time and first-use times are measured for every new company, not only founding ones; HQ can see the same numbers later (Sprint 29).
- The trials themselves need the founding businesses Muzi chooses; until then the findings log is empty and Sprint 27's "Done when" stays open on that point.
