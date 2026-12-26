# ADR-0143: Pilot results and the launch scope

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 50
- **Builds on:** ADR-0140 (starting point); ADR-0141 (go live); ADR-0142 (check-ins).

## Context

Sprint 50's done-when is "pilot results report shared with Muzi; launch scope confirmed" (milestone M8). The starting point holds the owner's estimates and weekly measurements; nothing yet compared them or produced a report. HQ had no single place to decide which modules and industries go into the public launch.

## Decision

1. **Settings → Pilot results** (`GET /setup/results`), per company:
   - Six measures, each comparing the owner's starting estimate with now:
     - enquiries a week, jobs finished a week, and % late, against the latest measurement;
     - days to an approval, hours to a first answer, and admin hours a week, against the owner's end-of-pilot answer when given, otherwise the measurement.
   - Each measure shows the change in %, whether it's better, and where "now" came from.
   - "Better on N of M", plus two weekly charts (jobs finished; % late), one measure each.
   - End-of-pilot answers (`PUT /setup/results/{company}/after`, stored as `kind = after`): the same three time questions, "how likely to recommend" (0 to 10), and what changed most.
   - **Report:** `GET /setup/results/pdf` makes an A4 PDF for all companies the person can set up, with no remote resources, for Muzi to share.
2. **HQ → Launch scope** (`hq_launch_scope`):
   - Every cell module and industry pack, marked in, later or out with a note. Core modules are always in.
   - "Mark the N still open as in" decides many at once.
   - **Confirm launch scope** needs every item decided. It records who, when and the counts as a platform setting (`launch.scope_confirmed`), and is audited (M8).
   - Deciding needs `packages.manage` (admins and finance).
   - The same table records which founding business confirmed each industry fits (Sprint 51). That needs `pilot.manage`.
3. **Privacy:** results are computed in the customer's cell from their own starting point and counts. HQ never sees them unless the customer shares the PDF. The launch scope is HQ's own data.

## Consequences

- The report is ready the day the pilot ends: owners answer the end-of-pilot questions and download it.
- Sprint 52's packages and website can follow the confirmed scope.
