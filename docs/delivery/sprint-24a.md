# Sprint 24A: Project timeline

- **Goal:** Plan bigger work by dragging: jobs that wait for others move with them, the critical path is visible, and you can see what slipped.
- **Status:** Done.
- **Done when:** A manager opens a job, adds jobs to it, links "cabling waits for parts", drags the parts job two days later and sees cabling and the handover move too, with Undo; red bars show what decides the finish date; after saving a baseline, slipped jobs show "+N days".

Competitor review: [sprint-24a](competitor-reviews/sprint-24a-project-timeline.md). Previews: [previews/sprint-24a](previews/sprint-24a/). Decision: [ADR-0054](../adr/0054-project-timeline.md).

## Leader review (summary)

| Leaders do                                                                                                                          | Their gap                                                                                                                                                               | We built                                                                                                                                                                                              |
| ----------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Smartsheet, monday.com, ClickUp, TeamGantt, Zoho Projects: drag-and-drop Gantt, dependencies, milestones, critical path, baselines. | Critical path and baselines on paid tiers (TeamGantt Business, monday.com still trial); a separate tool from the jobs; if dependents don't move, the plan is a drawing. | Any job becomes a project; waiting jobs move later by themselves with Undo; critical path and spare days in plain words; baselines with "+N days"; milestones; keyboard moves; included for everyone. |

## Delivered

- **API:**
  - `parent_id`, `milestone` and `baseline` on jobs; `work_job_dependencies` with lag days (RLS, company-scoped);
  - projects list; timeline with critical path, spare days, late and slipped days, checklist progress and what you can edit;
  - move with cascade (later only) and the list of what moved for Undo; links with loop and same-project checks; unlink; put a job in a project or make it a milestone; save a baseline;
  - job detail shows the project it's in or how many jobs it holds;
  - audit events and four assistant actions in `module.json`.
- **Web:**
  - timeline page (drag, resize, arrows, red critical path, today line, baseline ghosts, milestone diamonds, days/weeks, link mode, Undo, legend, "What waits for what", add a job or milestone);
  - Projects in the menu with span, progress and "Something's late";
  - link to the timeline from every job page.

## Verified

- **API:** 5 feature tests: critical path and spare days; cascade and undo, never pulling earlier, end before start refused; loops and links outside the project refused, lag; baseline slipped days and milestones; one level, company and workspace isolation (cross-tenant). Full suite 543 passed; PHPStan level 8 clean.
- **Web:** 4 tests: plain-words critical path and links; arrow-key move with Undo of the jobs that moved; link by two clicks with the loop message; baseline slip shown and editing hidden for viewers. All 146 web tests pass.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** the features leaders put on higher tiers are in by default, inside the jobs people already use. Moving one bar moves the right others and tells you which, with Undo. Every bar works with the keyboard.
- **Not 10:** weekends and public holidays aren't skipped yet, and there's no phone timeline (the phone shows the jobs list); budgets arrive in 24C.
