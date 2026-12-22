# ADR-0029: Visual builder, suggestions and group rules

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 14: owners see and edit workflows as a simple flow. Done when: a company owner builds a quote workflow by dragging steps, tests it and switches it on. The competitor review ([sprint-14-visual-builder](../delivery/competitor-reviews/sprint-14-visual-builder.md)) found good canvases (monday.com, Zoho Blueprint) but no safe path for staff to propose changes and no way for a holding company to enforce its rules inside its companies' processes.

## Decision

- **One definition, two views.** The builder edits the same JSON the engine runs (ADR-0028); each step may carry `ui: {x, y}` for its place on the canvas, which the engine ignores. No separate "diagram" format to drift out of step.
- **Canvas:** drag steps from a palette (or click to add: the keyboard and screen-reader path), move them by dragging, connect them with a step's link buttons ("If yes →", then click the target) or with the link fields in the settings panel (the accessible path). Branch arrows are labelled.
- **Settings panel** per step type, in plain words; text can use `{{job.reference}}` and `{{job.title}}`, shown on the canvas as “[job number]”.
- **Plain-English summary:** the canvas and step list describe each step in words; the server also writes a one-paragraph summary of every workflow (`Describer`) for lists and, later, for checking drafts made by chat and voice (Sprint 15).
- **Undo and redo** in the browser (Ctrl+Z / Ctrl+Shift+Z; moving a box counts once). **Version history**: every switched-on version is kept; "Restore as draft" brings an old one back to test and switch on again.
- **Admins switch on; staff suggest.** New permission `workflows.workflow.suggest` (staff, job leads, supervisors by default). A suggestion carries the steps as drawn and a note; company owners and admins (group owners and admins for group-wide workflows) are told and accept it into the draft or decline it with a reply. Accepting never switches anything on by itself.
- **Group rules.** A group admin can lock a step inside a company workflow (for example "quotes from R100 000 need the group owner's approval"). Others can't change it, remove it, lock or unlock steps, or route around it: it must stay reachable from the trigger. What happens after it, and where it sits on the canvas, stay the company's choice. Enforced on the server when the draft is saved.

## Consequences

- Owners build and change workflows without training; staff help improve them without risk.
- Holding companies like Gatsheni keep group-wide controls inside each company's own processes.
- Named people as approvers or assignees are kept when present but chosen from roles in the builder for now; picking named people comes with routing (Sprint 16).
