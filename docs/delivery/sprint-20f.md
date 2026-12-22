# Sprint 20F: Seeing and changing things

- **Goal:** Change things where you see them.
- **Status:** Done.
- **Done when:**
  - Calendar events stretch.
  - Documents are cards with previews.
  - Charts open the jobs behind them.
  - Workflow runs are pictures.
  - Steps move by drag or keys.
  - Routing rules are edited as sentences.
  - The phone approves several at once.

Decisions: [ADR-0041](../adr/0041-direct-manipulation-and-drill-down.md). Competitor review: [sprint-20f](competitor-reviews/sprint-20f-see-and-change.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Previews: [previews/sprint-20f](previews/sprint-20f/).

## Sub-sprints

| #     | Subject                | Delivered                                                                                                                                                                                                                    |
| ----- | ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20F.1 | Calendar and documents | Day view with blocks as long as each event, side by side when they overlap; drag the bottom edge to change the end; length buttons for keyboards. Documents as cards with a preview, status and signing progress with faces. |
| 20F.2 | Drill-down             | Late, due today and "nobody yet" tiles, and the "open jobs per person" bars, open the jobs list already filtered, with "Showing … · Show all".                                                                               |
| 20F.3 | Runs and steps         | Workflow runs as a picture (icons, colours, times, waits) and a dot strip per run; the same picture for test runs. Plain steps move by drag onto any "+", or up and down.                                                    |
| 20F.4 | Routing and approvals  | Routing rules edited as one sentence with word chips. "Approve several" on the phone, each approval checked on its own.                                                                                                      |

## Verified

- **API:** 422 tests, including approving several (your own refused one by one, others approved, unknown ones refused, limits).
- **Web:** 97 tests (stretching an event, drill-down filters from the address, moving steps, routing sentence with chips, run picture used everywhere).
- **Phone:** 41 tests (approve several).

## Personal data (POPIA)

No new personal data. Approving several writes the same audit entries as approving one by one.
