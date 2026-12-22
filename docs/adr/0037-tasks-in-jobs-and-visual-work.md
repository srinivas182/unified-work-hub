# ADR-0037: Tasks inside jobs, bulk changes and visual work screens

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner ("tasks are not in kanban or list instead its text"; "make all these in order")
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

The ease-of-use review found that "Jobs and tasks" (Sprint 7) had no tasks inside a job. A workflow's "task" step made a whole new job, so a job had no checklist and no progress. The board cards, the inbox and the dashboards were text. Leaders put checklists and progress on every card; Odoo users add checklist apps that show progress in list and kanban views. monday.com's My Work groups a person's items by date: past dates, today, this week, next week, later.

## Decision

- **Tasks inside a job** (`work_job_tasks`): title, owner, due date, order, done (when and by whom).
  - RLS, a global scope and guest-aware rows, like watchers.
  - People who can change the job manage the list. The person a task is given to can tick it off themselves.
  - The owner is told by email and push. Ticking off is in the job's history and fires `JobTaskDone`.
  - Endpoints: `POST jobs/{job}/tasks`, `PATCH`/`DELETE job-tasks/{task}`, `PUT jobs/{job}/tasks/order`, `GET me/tasks`.
  - Lists and the board load progress with one count query (`tasks_progress`), held by the query budget test.
- **Workflows:** the "task" step adds a task to the run's job (`Jobs::addTaskForWorkflow`) and waits for `JobTaskDone`. Runs that started before this still wait for their old task jobs.
- **Bulk changes** (`PATCH jobs/bulk`): up to 100 jobs at once, for priority, owner, due date or column. Each job gets the same checks as when changed alone; the ones a person can't change are skipped and listed.
- **Screens:**
  - The jobs board comes first. Cards show a priority edge, a face, a due chip and checklist progress. Columns highlight as you drag, and a keyboard "Move to" menu does the same without a mouse.
  - The jobs list has edit-many with a toolbar.
  - My work shows my tasks first, then my jobs in date columns (late, today, this week, later).
  - The calendar has month, week and day views, with drag to move an event to another day or hour.
  - The inbox shows faces, the channel, the latest words and one-click actions.
  - Dashboards have a 14-day trend chart, bars per company or person, and tiles each person chooses (`PUT me/preferences/dashboard`).
- **Charts** are drawn in SVG without a library. They use the validated categorical slots 1 and 2 for light and dark, one axis, a tooltip on hover or focus, and a table view.

## Consequences

- "Task" now means a line in a job's checklist everywhere: workflows, My work, the phone (offline ticking is queued like status changes).
- A job can have up to 100 tasks. Bigger pieces of work become separate jobs linked to each other.
