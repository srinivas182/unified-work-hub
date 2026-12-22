# Sprint 13: Workflow engine

- **Weeks:** 25–26
- **Goal:** Workflows run as data that businesses can change.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A workflow is changed and tested without any code change; running jobs are unaffected.

Decisions: [ADR-0028](../adr/0028-workflow-engine.md). Competitor review: [sprint-13](competitor-reviews/sprint-13-workflow-engine.md). Previews: [previews/sprint-13](previews/sprint-13/).

## Sub-sprints

| #    | Subject                  | Delivered                                                                                                                                                                                                         |
| ---- | ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 13.1 | Definitions and versions | Workflows module: workflows per company or group, drafts, numbered versions frozen by a database trigger, checks before saving (no loops).                                                                        |
| 13.2 | Pinned runs              | Runs keep the version they started on; switching off stops new runs only.                                                                                                                                         |
| 13.3 | Steps                    | Trigger, task (optionally wait until done), condition, approval (via the approval rules), message (people or the client), escalation (optionally after working time), handover (person, role or another company). |
| 13.4 | Test runs                | Sample job and assumptions in, plain-language trace out; nothing created or sent.                                                                                                                                 |
| 13.5 | Screens                  | Workflows list with starters, workflow page (steps in plain words, test run, switch on/off, versions, runs), workflow history on the job page.                                                                    |

## Verified

- **API:** 345 tests (PHPStan level 8, Pint). New tests cover change-and-test without code with old runs staying on version 1, approval wait and cross-company handover, waiting for a task, broken workflows refused, publish rights, frozen versions and other workspaces.
- **Web:** 49 tests.

## Carried forward

- **Sprint 14:** visual builder (drag and drop) on the same definition; admin switch-on and staff suggestions; locked group steps.
- **Sprint 15:** drafts from chat and voice.
