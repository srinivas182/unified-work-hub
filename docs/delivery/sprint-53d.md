# Sprint 53D: Numbers on the pages left over

- **Goal:** Every list page and every HQ page opens with its numbers.
- **Status:** Done. Next: 53E, summary strips on detail pages.
  - Decision: [ADR-0146](../adr/0146-numbers-on-every-page.md), section "Sprint 53D".
  - Previews: [previews/sprint-53d](previews/sprint-53d/) (sample data).

## Leader review

| Leader                     | What they do                                                        | Their gap                                     | What we built                                                      |
| -------------------------- | ------------------------------------------------------------------- | --------------------------------------------- | ------------------------------------------------------------------ |
| Jobber, Zoho Desk and Xero | Numbers on a dashboard or homepage (reviewed in Sprints 53A to 53C) | Pages other than the dashboard open on a list | Every list page and HQ page now opens with its numbers and a chart |

Details in the [competitor review](competitor-reviews/sprint-53d-remaining-numbers.md).

## Built

- **Sales:**
  - The board keeps its own cards and gains the trends.
  - Trends: won each week, and open deals by stage (in rands).
- **Projects:**
  - Projects running, with late jobs, and finishing in 30 days.
  - How far each project is.
- **My work:** my open jobs, late, due today, checklist items for me, and what I finished this week.
- **Workflows:**
  - Switched on, runs this week, waiting on someone, and stopped with a problem.
  - Runs by workflow.
- **Fleet:** vehicles, without a driver, papers due and papers expired.
- **Help articles:**
  - Published, drafts to check, times read, and found helpful.
  - Most read.
- **HQ:**
  - **Cells:** customers per cell, workspaces not reporting.
  - **Status page:** uptime, incidents, average time to fix.
  - **Quarantines:** quarantined now, waiting for a second person.
  - **Security compromises:** customers and Regulator not told yet.
  - **Security reports:** new, valid and still to fix, rewards paid.
  - **Sign-ups:** today, this week, this month, trials.

## Verified

- **Every page answers** with its tiles.
- **My work counts only my own jobs.** Another person's jobs don't appear.
- **Access:**
  - Guests can't see fleet or sales numbers.
  - HQ support staff can't see security reports or sign-up numbers. They can see the status page.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1122 of 1122 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Planned

- **53E:** summary strips on detail pages.
- **53F:** the phone app, every screen and role.
- **53G:** role-by-role walkthrough.
