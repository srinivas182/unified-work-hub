# Competitor review: project timeline (Sprint 24A)

| Product       | What they do                                                                                 | Gap for our customers                                                                                     |
| ------------- | -------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Smartsheet    | Gantt with dependencies, critical path, baselines; dependents reschedule.                    | Spreadsheet-first and priced per seat in dollars; a separate tool from where the work is done.            |
| monday.com    | Timeline and Gantt views from the Standard plan; dependencies; critical path still in trial. | Critical path not generally available; Gantt is a view on a board, not tied to service jobs.              |
| ClickUp       | Gantt with dependencies, critical path, rescheduling of dependents.                          | Heavy settings; their own guidance warns that without auto-rescheduling you manage a drawing, not a plan. |
| TeamGantt     | Simple drag-and-drop Gantt.                                                                  | Critical path only on the Business plan; separate from jobs, inbox and approvals.                         |
| Zoho Projects | Gantt, dependencies, baselines, milestones.                                                  | Baselines and critical path on higher tiers; many screens to learn.                                       |

## What we built instead

- Any job becomes a project; its jobs keep their comments, checklists, time targets and workflows.
- Drag to move, drag the end to resize, or use the arrow keys; jobs waiting for it move later by themselves, with "N jobs moved with it · Undo".
- Critical path in red and spare days in plain words, included for everyone, not a higher tier.
- A baseline with "+N days" slipped per job; milestones as diamonds.
- Link jobs by clicking the first then the second; loops explained by name.
