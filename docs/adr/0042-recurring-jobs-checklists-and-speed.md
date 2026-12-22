# ADR-0042: Repeating jobs, reusable checklists, and showing speed

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 20G
- **Related:** ADR-0037 (tasks inside jobs), ADR-0025 (approvals scheduler pattern)

## Context

Field businesses repeat work: monthly server checks, weekly rounds, quarterly services. Each time, the same checklist is typed again. Performance work (Sprint 20) was real but invisible to the people using the app.

## Decision

1. **Checklists** (`work_task_templates`, company-scoped RLS) are named lists of tasks with an optional "due after N days". They can be added to any job in one tap, and the tasks go into the job's checklist as usual.
2. **Repeating jobs** (`work_recurring_jobs`, company-scoped RLS):
   - Each makes a job every N days, weeks or months, with an owner, a priority, a due date and an optional checklist.
   - The jobs are system-created like workflow jobs, and carry their source ("Recurring: …").
   - Keeping repeating jobs needs the right to create jobs in that company. Giving them to someone else also needs the right to assign.
3. **Scheduling** follows the approvals pattern.
   - `work_recurring_due` holds only ids and times, with no RLS.
   - `work:recurring` runs every 15 minutes and queues one job per workspace. That job does the work inside the workspace's own context.
   - A missed run makes one job and moves on to the next future date, never a pile.
4. **Speed panel.** The browser measures how long each API answer took and how long the page took to open, and shows it under Preferences in plain words (fast, OK, slow). It stays in that tab and is never sent anywhere.
5. **Pictures for empty screens.** Every empty screen shows a small original drawing in the company's colour around the thing that will be there.
6. **Screens per journey** (`docs/ux/screens.md`) adds the screens for each discovery journey, using the maintained previews.

## Consequences

- Repeating jobs can't change company once made, so people make a new one instead. This keeps permissions and numbering simple.
- Server-side speed monitoring for HQ remains part of the Sprint 31 load-test work.
