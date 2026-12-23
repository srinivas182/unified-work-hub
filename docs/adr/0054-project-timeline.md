# ADR-0054: Project timeline: jobs inside a project, dependencies, critical path and baselines

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 24A

## Context

Bigger work (a Wi-Fi rollout, an office move) is many jobs in an order: cabling can't start until the parts arrive. Teams plan this in spreadsheets or a separate Gantt tool, so the plan and the jobs drift apart. Leaders (Smartsheet, monday.com, ClickUp, TeamGantt, Zoho Projects) offer drag-and-drop timelines, but put dependencies, critical path and baselines on paid tiers, and dependents that don't move by themselves leave you with a drawing rather than a plan.

## Decision

1. **A project is a job that holds jobs.** `work_jobs.parent_id` puts a job inside a project, one level only, in the same company. There is no separate project table: projects get comments, files, watchers, time targets and workflows for free, and any job can become a project from its page ("Plan this as a project on a timeline"). `milestone` marks a zero-length job (start = end).
2. **Dependencies are finish-to-start with lag days.** `work_job_dependencies (job_id waits for depends_on_id, lag_days)`, company-scoped with RLS. Both jobs must be in the same project. Links that would make a loop are refused (422 `loop`) with the jobs named in plain words.
3. **Moving pushes waiting jobs later, never earlier.** `POST /jobs/{job}/timeline/move` saves through `JobService::update` (history, events, workflows as usual), then pushes each waiting job to start the day after what it waits for (plus lag), keeping its length. Jobs are never pulled earlier automatically: people may have planned slack on purpose. The answer lists every job that moved with before/after dates, so the screen offers **Undo**, which moves each job back without cascading.
4. **Critical path and spare days are worked out on read**, in South African calendar days: a backward pass from the project's last finish gives each job's latest finish; spare days = latest finish − planned finish. Zero spare days means critical (red). Nothing is stored, so it can't go stale.
5. **Baselines** copy each job's planned dates into `work_jobs.baseline` (JSON) when someone presses "Save a baseline"; the timeline shows grey ghost lines and "+N days" per job. Saving again replaces it (who and when are kept on the project and in the audit log).
6. **Permissions** follow jobs: you see jobs you can see; you drag only jobs you can update. A read-only viewer sees the timeline without editing controls.
7. **Accessible by keyboard:** every bar is a button with its dates and spare days in its name; arrow keys move it a day, Shift+arrows change the end. "What waits for what" lists links as sentences with remove buttons.
8. **Actions** published in `module.json` for the assistants: `work.timeline`, `work.move-on-timeline`, `work.waits-for`, `work.baseline`.

## Consequences

- No second project model to keep in sync; reporting on projects is reporting on jobs.
- One level of nesting keeps the screen and the maths simple; programmes of projects are out of scope for now.
- Working days and public holidays are not yet skipped (calendar days are used); resource levelling is not done.
- Budgets and live cost against them come in 24C on the same project job.
