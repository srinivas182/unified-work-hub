# Sprint 25A: Service desk

- **Goal:** Client problems are logged as tickets with reply and fix time targets, shown on a board with live countdowns; a ticket can become a job.
- **Status:** Done.
- **Done when:** An owner turns on the desk; a call is logged as an urgent ticket; the board shows "Reply in …" and "Fix in …" and turns red when late; moving to "Waiting on the client" pauses the clock; "make it a job" creates the on-site job, and finishing that job marks the ticket fixed.

Competitor review: [sprint-25a](competitor-reviews/sprint-25a-service-desk.md). Previews: [previews/sprint-25a](previews/sprint-25a/). Decision: [ADR-0058](../adr/0058-service-desk.md).

## Leader review (summary)

| Leaders do                                                                                                                    | Their gap                                                                                                                                                          | We built                                                                                                                                                                                         |
| ----------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Zendesk, Freshdesk, Jira Service Management, HubSpot: SLA timers by priority, business hours, pause rules, pre-breach alerts. | SLA management on top tiers (~$115/agent/month for Zendesk Suite Professional); pausing via automations or still ticking on screen; tickets apart from field jobs. | Tickets are jobs; reply and fix countdowns in working hours on each card, most urgent first; "paused" shown plainly; ticket to job in one press, fixed when the job is done; no per-agent price. |

## Delivered

- **API:** the `Desk` module (settings, ticket details), turning the desk on (ticket type, statuses, default time targets per priority), the board with clocks and counts, logging tickets (linked to the client by email or phone), ticket details, making a job (linked, ticket waits, fixed when the job is done); Work and Targets contract additions; three assistant actions.
- **Web:** Service desk page (turn on with the starting targets, board with live countdowns, drag or menu to move, all / mine / nobody's, log a ticket); a Support ticket panel on the ticket's page (who asked, clocks, make it a job).

## Verified

- **API:** 4 feature tests: turned on once by an owner with four rules; reply and fix countdowns, late counts, reply stopped on the first move, fix paused while waiting; ticket to job, ticket waiting and paused, fixed and met when the job is done; company and workspace isolation (cross-tenant). Full suite 563 passed; PHPStan level 8 clean.
- **Web:** 4 tests: countdown wording; board with countdowns and moving by menu; turning the desk on; making a job from the panel.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** what's late is obvious at a glance, the clock stops while you wait on someone else, and field work starts from the ticket without retyping. It costs nothing extra per person.
- **Not 10:** tickets don't yet arrive from email, WhatsApp or a client portal on their own (25B), and there's no "someone else is replying" warning.
