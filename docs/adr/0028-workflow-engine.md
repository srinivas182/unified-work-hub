# ADR-0028: Workflow engine

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 13: workflows run as data that businesses can change (ADR-0008). Done when: a workflow is changed and tested without any code change, and running jobs are unaffected. The competitor review ([sprint-13-workflow-engine](../delivery/competitor-reviews/sprint-13-workflow-engine.md)) found powerful automation in Zoho, Odoo and monday.com, but with no safe test mode and changes that hit work already in progress.

## Decision

### Model

- **Workflow** (per company, or group-wide) with **versions**. One draft at a time; switching it on publishes it as the next numbered version, which a database trigger then freezes. Turning a workflow off stops new runs; runs in progress finish on their version.
- **Run**: one per job per workflow start, pinned to `version_id`. Its history (`wf_run_steps`) is a plain-language line per step.
- **Definition** (JSON): steps joined by links, starting at one trigger. Step types: trigger, task, condition, approval, message, escalation, handover. Checked before saving: known types, required fields, links to real steps, exactly one trigger, at most 60 steps, **no loops** (runs go forward only).

### Engine

- One walk for live runs and test runs; only the *effects* differ (`LiveEffects` acts through other modules' published contracts; `DryEffects` only describes).
- Waits: approval (resumed by `ApprovalDecided` with `source_module = workflows`), task (resumed by `JobClosed` of the task job), timer (escalation after N working minutes; `workflows:wake` every minute via an id-and-time table).
- Facts available to conditions and text: `job.*` (read live at each step, including custom fields and where the job came from) and `event.*` (from the trigger).
- **Who:** the job owner, a named person, or a role; for tasks and handovers a role means the least busy person in that role (fewest open jobs).

### Authority and safety

- Runs act as the workflow, not as a person: they use contracts that skip personal permission checks (`Jobs::createForWorkflow`, `Jobs::handOver`, `ApprovalRequests::askFor`, `ClientMessages::tellJobClient`). The control is at **switch-on**: only people with `workflows.workflow.publish` for the company can switch a workflow on, and a handover to another company needs publish rights there too.
- Runs execute inside the whole group's tenant context, so a handover to another company works; everything stays inside the group.
- Jobs that workflows create don't start workflows (their source is set before `JobCreated` goes out), plus a depth guard.
- Messages to the client go back to the job's own conversation; on WhatsApp only inside the 24-hour window (otherwise the step is skipped and says why).

### Test runs

`POST /workflows/{id}/test` with a sample job (title, priority, where it came from, custom fields such as the quote amount), the new status for status triggers, and what to assume (approved or not, still open when a wait ends). Nothing is created or sent. The answer says whether it would start and what each step would do, in plain language.

## Consequences

- Changes are safe to make during the working day: tested first, then switched on as a new version, with running work untouched.
- The visual builder (Sprint 14) edits the same definition; chat and voice (Sprint 15) produce drafts of it.
- Starters (urgent jobs, big quotes, enquiries) are data and can grow into industry packs.
