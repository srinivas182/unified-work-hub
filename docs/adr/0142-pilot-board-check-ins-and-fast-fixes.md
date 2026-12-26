# ADR-0142: Pilot board, weekly check-ins and fast fixes

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 49B
- **Builds on:** ADR-0141 (go live); ADR-0030 (feedback to HQ); ADR-0021 (HQ sees counts, never business data).

## Context

Sprint 49 also asks for a daily support channel on WhatsApp, fast fixes from pilot feedback, and weekly check-ins with each company. HQ had customers, cells and an ideas-and-issues inbox. It had nowhere to follow the pilot as a whole, write down the check-ins, or see which pilot feedback was waiting too long.

## Decision

1. **HQ → Pilot** (`GET /hq/pilot`) is a board of the customers HQ adds to the pilot (`hq_pilots`).
   - Tiles: in the pilot, live, average days live, check-ins due, and feedback waiting over a day.
   - A card per customer:
     - stage, and days live (from `went_live_at`, ADR-0141);
     - who HQ talks to;
     - health dots for the last six check-ins;
     - the next check-in (seven days after the last one, or after joining) in red when due;
     - open actions;
     - open feedback, with how much is late.
   - The pilot's feedback list puts what's waiting first and links to answering it.
2. **Weekly check-ins** (`hq_checkins`), on the customer page:
   - the date;
   - health ("going well", "needs attention" or "at risk");
   - notes;
   - actions, each with who and when, ticked off as they're done.

   Recording and ticking needs the new ability `pilot.manage`, held by support, admins and owners. Finance can see the board. Every change is in HQ's audit log.

3. **Fast fixes:** pilot feedback that is still "new" after 24 hours is marked late, counted on the board, and asks for "answer today". It flows through the existing inbox, reply and changelog, so the customer hears back as before.
4. **Daily support on WhatsApp:** the existing help button opens a chat with the support number HQ sets under Platform keys ("Our WhatsApp"), with its hours, from every page, and from Go live once a workspace is live. Nothing is configured on a server by hand.
5. **No business data in HQ:** check-ins hold HQ's own notes. The board reads counts and stages from the control plane, and feedback that customers chose to send.

## Consequences

- Weekly rhythm: the board shows who's due, the customer page holds the history, and Sprint 50's results can quote the check-ins.
- Pilot problems can't sit unanswered unnoticed; a late item stays red until someone answers it.
