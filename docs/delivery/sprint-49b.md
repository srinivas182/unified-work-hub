# Sprint 49B: Pilot board, weekly check-ins and fast fixes

- **Goal:** HQ supports the live pilot day to day: WhatsApp help, quick answers to feedback, and a weekly check-in with each company.
- **Status:** Done. **Sprint 49's build work is complete**; what's left is going live in production and holding the check-ins.
  - Decision: [ADR-0142](../adr/0142-pilot-board-check-ins-and-fast-fixes.md).
  - Previews: [previews/sprint-49b](previews/sprint-49b/) (sample data).

## Leader review

| Leader                               | What they do                                                          | Their gap                                                                                               | What we built                                                                                             |
| ------------------------------------ | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| HubSpot (customer success workspace) | A workspace for success managers with health scores, trends and usage | Service Hub Professional and Enterprise only; one health score on Professional; a Service Seat per user | A pilot board built into HQ: days live, health over check-ins, check-ins due, open actions, late feedback |

Details in the [competitor review](competitor-reviews/sprint-49b-pilot-board.md).

## Built

- **HQ → Pilot:**
  - Five tiles: in the pilot, live, average days live, check-ins due, and feedback waiting over a day.
  - A card per customer: stage, days live, who we talk to, health dots for the last six check-ins, next check-in (red when due), open actions, and feedback (with how much is late).
  - "Add to the pilot" finds a customer by name.
  - The pilot feedback list puts the oldest unanswered first ("answer today"), with a link to answer it.
- **Weekly check-ins on the customer page:**
  - Each check-in has a date and health ("going well", "needs attention" or "at risk"), notes, and actions with who and by when.
  - Actions are ticked off as they're done.
- **WhatsApp support every day:** the help button on every page, and on Go live once live. The number and hours come from HQ → Platform keys.

## Verified

- **The board:**
  - It shows a live customer's seven days live, the check-in that's due, and the one feedback item waiting over a day.
  - Answered feedback and customers outside the pilot don't count.
- **Check-ins:**
  - Refused for a customer not in the pilot, or with a health that doesn't exist.
  - A check-in with two actions is recorded, one action is ticked, and the board moves the next check-in a week on with one action open.
  - Every change is audited.
- **Permissions:** finance can see but not change; admins can't add a customer that doesn't exist.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1065 of 1065 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For HQ:** one board says who needs a call this week and what's waiting.
- **For pilot customers:** help on WhatsApp, and feedback answered within a day.

## Planned

- **Sprint 50:** pilot results against the starting point, and confirming the launch scope.
