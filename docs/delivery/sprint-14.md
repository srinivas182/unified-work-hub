# Sprint 14: Visual workflow builder

- **Weeks:** 27–28
- **Goal:** Owners see and edit workflows as a simple flow.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A company owner builds a quote workflow by dragging steps, tests it and switches it on.

Decisions: [ADR-0029](../adr/0029-visual-builder.md). Competitor review: [sprint-14](competitor-reviews/sprint-14-visual-builder.md). Previews: [previews/sprint-14](previews/sprint-14/).

## Sub-sprints

| #    | Subject               | Delivered                                                                                                          |
| ---- | --------------------- | ------------------------------------------------------------------------------------------------------------------ |
| 14.1 | Canvas and palette    | Drag steps on, move them, connect them with link buttons; labelled branch arrows; click-to-add for keyboard users. |
| 14.2 | Settings panel        | Per-type settings in plain words; who, conditions, timings, links; text placeholders shown as “[job number]”.      |
| 14.3 | Plain-English summary | Step-by-step words on the canvas; one-paragraph summary for every workflow from the server.                        |
| 14.4 | Undo and versions     | Undo/redo (Ctrl+Z); version list with "Restore as draft".                                                          |
| 14.5 | Switch on and suggest | Admins switch on; staff send their drawing as a suggestion; admins accept into the draft or decline with a reply.  |
| 14.6 | Group rules           | Group admins lock steps; companies can't change, remove or bypass them (server-enforced).                          |

## Verified

- **API:** 348 tests (PHPStan level 8, Pint), including building, testing and switching on a quote workflow as the builder sends it, suggestions, group rules and restoring versions.
- **Web:** 51 tests, including adding steps, connecting, undo/redo, saving, switching on and suggesting.

## Carried forward

- **Sprint 15:** chat and voice turn into drafts that open in this builder; custom forms and company wording.
- **Sprint 16:** pick named people in the builder; routing.
