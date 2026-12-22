# Sprint 20G: Finishing and the final rating

- **Goal:** Close the last gaps so that every sprint from 1 to 20 is at least 9 out of 10.
- **Status:** Done.
- **Done when:**
  - Repeating jobs and checklists work.
  - Empty screens have pictures.
  - Speed is visible to the person.
  - Each discovery journey has its screens.
  - The scorecard is re-rated.

Decisions: [ADR-0042](../adr/0042-recurring-jobs-checklists-and-speed.md). Competitor review: [sprint-20g](competitor-reviews/sprint-20g-finish.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Screens per journey: [screens.md](../ux/screens.md). Previews: [previews/sprint-20g](previews/sprint-20g/).

## Sub-sprints

| #     | Subject                       | Delivered                                                                                                                                                                                  |
| ----- | ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 20G.1 | Repeating jobs and checklists | "Repeating jobs" page: repeating jobs written as one sentence, paused or restarted in one tap; checklists with due days; "Add a checklist" chips on every job. Scheduler every 15 minutes. |
| 20G.2 | Pictures and speed            | A drawing on every empty screen in the company's colour. "How fast it is for you" under Preferences: typical answer, page open time, last answers as bars.                                 |
| 20G.3 | Screens per journey; My Buddy | `docs/ux/screens.md` for owners, admins, staff and HQ. My Buddy planned as Sprint 47B, and the website bot in Sprint 30 (added in 20D).                                                    |
| 20G.4 | Final rating                  | Every sprint is now at least 9 out of 10 (see the scorecard). The honest caveats are listed there.                                                                                         |

## Verified

- **API:** 426 tests, including checklists (kept, added to a job, changed), repeating jobs (made when due, with the checklist and owner, once, then a month on), permissions, and isolation between companies and workspaces.
- **Web:** 99 tests (repeating jobs as a sentence, checklist list, speed words).

## Personal data (POPIA)

- Speed timings stay in the browser tab.
- Repeating jobs store the owner's id only, like any job.
