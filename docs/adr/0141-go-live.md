# ADR-0141: Go live

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 49A
- **Builds on:** ADR-0139 (stage and safeguards); ADR-0140 (imports and starting point).

## Context

Sprint 49 takes Gatsheni Holdings, Ekasi iT Solutions and Julocode live with real work. The owner needs to see, company by company, what's ready, finish what isn't, and say "we're live". HQ needs to know when each workspace went live, for the pilot board and the results.

## Decision

1. **Settings → Go live** (`GET /setup/go-live`) shows five checks per company. Each is computed from what the product already knows, not ticked by hand:
   - **set up:** the company was set up from a description or a copied set-up (the audit trail's first `setup.company.applied` or `setup.bundle.applied`);
   - **staff:** at least two people who can be given work;
   - **open work:** any open job, or one made this week;
   - **messages:** WhatsApp or an email inbox connected (Integrations);
   - **starting point:** recorded (ADR-0140).

   Each open check says how to finish it and links there. A ring shows the whole workspace's progress, and Home shows a slim "Getting ready to go live" card to owners until they're live.

2. **"We're live"** (`POST /setup/go-live`, group owners and admins):
   - Only the hosting safeguards are required: the workspace must be at "ready", which HQ sets.
   - Open checks are listed for the owner to confirm ("Go live anyway").
   - Going live:
     - sets the stage to live;
     - measures every company the owner can set up, so go-live day is on record;
     - is audited;
     - queues `ReportWentLive`, which tells the control plane (`PUT /internal/v1/directory/groups/{id}/live`).
   - Saying it again changes nothing.
3. **The control plane takes "live" only from the workspace's own cell, and only from "ready".** It records `went_live_at` once. HQ moving a workspace to live (ADR-0139) records it too.

## Consequences

- Going live is the owner's decision, made with everything in view. Privacy stays HQ's gate.
- HQ's pilot board (49B) can show days live, and the results (Sprint 50) start from go-live day's measurements.
