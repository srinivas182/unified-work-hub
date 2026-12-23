# Sprint 25D: Staff records and onboarding

- **Goal:** Know who works where, and track a new hire's first weeks (and a leaver's last) without a separate HR tool.
- **Status:** Done.
- **Done when:** A new starter is added with their manager and start date; an onboarding checklist falls due from the start date and the manager sees progress; the starter is invited and sees their record when they join (Sprint 25 "done when", onboarding part).

Competitor review: [sprint-25d](competitor-reviews/sprint-25d-staff-onboarding.md). Previews: [previews/sprint-25d](previews/sprint-25d/). Decision: [ADR-0061](../adr/0061-staff-records-and-onboarding.md).

## Leader review (summary)

| Leaders do                                                                                                                  | Their gap                                                                                                    | We built                                                                                                                                                                                                                   |
| --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| BambooHR, Sage HR, HiBob, Personio: employee records, onboarding and offboarding checklists, preboarding, progress reports. | Onboarding on higher plans; a separate HR tool from the work; too much personal data collected at the start. | Minimal records; onboarding and leaving checklists as jobs from the company's own checklists, due from the start date or last day, owned by the manager; invite by email or WhatsApp in the same step; plain status words. |

## Delivered

- **API:** Staff module (`staff_records`, RLS); list with joining, leaving and left, search; add a starter (checklist job, invite); edit; invite again; leaving (last day, leaving checklist); `staff/me`; record links to the account when the invite is accepted. `Work\Contracts\Jobs` gained `checklists`, `applyChecklist`, `taskProgress`; checklists accept days before a start date. `Identity\Contracts\Invitations::inviteStaff` (baseline staff role for people who keep staff records).
- **Web:** Staff page (cards with status, progress and late tasks; tabs; search); "Add a new starter" with a clear "what happens next"; staff record (checklists, first-day note, details, contact, invite, leaving); Staff in the menu; checklist days before a start date in Recurring work.

## Verified

- **API:** 3 feature tests: adding a starter (tasks due from the start date and given to the manager, invite emailed, manager sees the team read-only, invite accepted links the record, status moves to settling in); validation, permission, cell normalising, WhatsApp invite, leaving checklist, audit; isolation across companies and workspaces. Full suite 575 passed; PHPStan level 8 clean.
- **Web:** 6 tests: status words; cards with progress, late tasks and invite state; adding a starter and the summary; no invite without a way to reach them; record with first-day note and leaving; read-only for a manager.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** one short form gives a new hire a record, a dated checklist for their manager and an invite; progress and late tasks are visible at a glance, and it all runs where the work already happens.
- **Not 10:** checklist tasks all go to the manager (no per-task "who", such as IT or the new starter, yet), and documents to sign and leave come in Sprint 26.
