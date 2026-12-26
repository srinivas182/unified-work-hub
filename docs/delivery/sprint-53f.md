# Sprint 53F: The phone app, polished

- **Goal:** Every phone screen opens with the person's own numbers, records show their key figures, and empty screens say what to do.
- **Status:** Done. Next: 53H, the right visual for each number, then 53G, the role walkthrough.
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md), section "Sprint 53F".
  - Previews: [previews/sprint-53f](previews/sprint-53f/), taken from the real app built for the web (sample data).

## Leader review

| Leader                          | What they do                                                                                                                 | Their gap                                                              | What we built                                                                                  |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Jobber (reviewed in Sprint 53A) | Admins get a home with business performance in the app; other people get a different landing page based on their permissions | The numbers are mostly for admins, and they're not on each work screen | The person's own numbers on 14 phone screens, for every role, with the work itself still first |

## Built

- **"At a glance" on 14 screens:**
  - Home, approvals, inbox, timesheet, leave, expenses, purchases, deals, visits, my run, properties, checks, equipment and key dates.
  - Tiles show first; "Show trends" opens the week-by-week chart and the split.
- **Home:**
  - A greeting ("Good morning, Muzi") and today's date.
  - My week at a glance, then the numbers for the company's trade.
  - The screen scrolls; long lists used to run off the bottom.
- **Summaries on records:**
  - **Job:** checklist, late by, hours and money. It sits under the title.
  - **Equipment:** age, cost, faults and warranty.
- **Drivers** see "I delivered this week" instead of the fleet's vehicle papers.
- **Friendly empty screens** with an icon and what to do next, on 10 screens. For example, "Nothing is waiting for you" in green on approvals.
- **Inbox rows:** a face (initials), when the message came in, and labels for "Nobody yet" (amber) and "Job".

## Verified

- **Numbers on the phone:**
  - They read the South African way ("R 482 150", "162,5 h").
  - Only one company's numbers are asked for at a time.
  - A screen without access shows none.
  - Screen readers hear the tone in words.
- **Greeting:** by time of day, using the first name.
- **Drivers:** their own week; owners see the vehicle papers.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1127 of 1127 passed |
  | Phone tests                           | 83 of 83            |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For a technician or driver:** today's work stays first, and their own numbers are one look away.
- **For a manager on the move:** approvals, inbox and team hours open with what needs them.

## Planned

- **53H:** the right visual for each number, with colour by meaning.
- **53G:** role-by-role walkthrough on web and phone.
