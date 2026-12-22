# Acceptance on staging (Sprints 18–20)

Muzi and his teams walk through their real scenarios on staging. Nobody depends on staging for real work yet (see the [sprint plan](../sprint-plan.md), phase 4).

| Document                                        | What it's for                                                                                  |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| [IT services pack v1](it-services-pack.md)      | How Ekasi's and Julocode's work maps onto the industry packs                                   |
| [Gatsheni group rules](gatsheni-group-rules.md) | Approval limits, time targets and routing for the group                                        |
| [Baseline measures](baseline-measures.md)       | What we measure before and during the pilot (for Muzi to agree)                                |
| [Walkthrough scripts](walkthrough-scripts.md)   | Step-by-step scenarios for each company and for field staff (Sprint 19)                        |
| [Learnings and decisions](learnings.md)         | What we changed after the walkthroughs and what it means for the rest of the build (Sprint 20) |

## Setting up staging

```bash
php artisan uwh:acceptance-workspace --owner-email=<Muzi's email>
```

This creates Gatsheni Holdings with Ekasi iT Solutions and Julocode, their people (sample names on `.invalid` addresses, so no email reaches anyone), and sets everything up **through the real API** as the person who would do it:

- the industry packs: words, job forms, starter workflows;
- Gatsheni's approval limits and time targets;
- the group inbox and routing;
- sample clients and jobs.

It prints the web address, the group inbox address and one password for everyone. It refuses to run on production.

## What needs Muzi

- The walkthroughs themselves (Sprint 19), with each company.
- Agreeing the baseline measures and the group rules (the values here are proposals).
- Real mailboxes and WhatsApp numbers, given to us as secrets, not in chat.
