# ADR-0022: Jobs and tasks

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 7 makes every piece of work a job with an owner and a deadline. The domain model defines a job as any unit of work (request, task, ticket, project, work order). Jobs come from many places later (email, WhatsApp, forms, workflows), so the core must be stable and event-driven.

The competitor review ([sprint-07-jobs](../delivery/competitor-reviews/sprint-07-jobs.md)) found:

- **Bitrix24:** rich task roles and views;
- **Odoo:** project-specific stages and portal sharing that often needs access-rights work;
- **monday.com:** guests only on whole boards;
- **nobody:** gives group-wide job numbering per company, or internal notes the database itself hides from clients.

## Decision

**Work module** (`app/Modules/Work`, cell role), with tables prefixed `work_` (`jobs` is Laravel's queue table).

- **Job:**
  - fields: company, type, number and reference per company (e.g. `EKA-42`, from a locked counter), title, description, status and its category (`open`, `active`, `done`, `cancelled`), priority (`low` to `urgent`), owner, creator, start, due, closed and last activity times, custom fields (JSONB, for later field definitions), archive time;
  - indexes for board, owner and deadline queries.
- **Job types and statuses are data** (ADR-0008):
  - group-wide or per company;
  - every group starts with "Job" (To do, In progress, Waiting, Done, Cancelled);
  - at least one done status is required;
  - a status still used by jobs can't be removed;
  - renaming a status, or changing its category, updates jobs at once.
- **Watchers:** the owner, the creator, anyone mentioned or commenting, and people who choose to watch.
- **History:** `work_job_activities` records what happened in plain terms, with visibility (`everyone` or `internal`). Security-relevant events (created, assigned, archived, shared) also go to the audit log.
- **Domain events** (published in `module.json`): `JobCreated`, `JobAssigned`, `JobStatusChanged`, `JobClosed`. They feed workflows, time targets and the inbox in later sprints.

**Access** (on top of RLS):

| Permission              | Meaning                                                                     |
| ----------------------- | --------------------------------------------------------------------------- |
| `work.job.view`         | All jobs in the company                                                     |
| `work.job.view-own`     | Jobs the person owns, created or watches (guests: shared jobs)              |
| `work.job.create`       | Create jobs                                                                 |
| `work.job.update`       | Change any job                                                              |
| `work.job.update-own`   | Change own jobs; for guests, move shared jobs along (status and dates only) |
| `work.job.assign`       | Give jobs to people                                                         |
| `work.job.archive`      | Archive and restore jobs                                                    |
| `work.job.share`        | Share jobs with guests                                                      |
| `work.comment.create`   | Comment and add files                                                       |
| `work.comment.internal` | Internal notes (sensitive)                                                  |
| `work.type.manage`      | Job types and statuses                                                      |
| `work.view.share`       | Shared saved views                                                          |

- **Defaults:**
  - staff see all their company's jobs but change only their own;
  - supervisors and job leads assign and share;
  - clients read and comment;
  - suppliers and contributors may also move shared jobs along.
- **Owners** must be people with a paid role in that company, checked through the published `Identity\Contracts\People`.
- **Giving roles:** holding `x` covers giving `x-own` when roles are given (so supervisors can invite guests).

**Comments and files**

- **Mentions:**
  - written `@[Name](user-id)`;
  - only people who can see the comment are notified (staff of the company; for comments everyone sees, also the job's guests);
  - mentioned people start watching.
- **Editing:** comments can be edited for 15 minutes; deleting leaves a "removed" placeholder.
- **Internal notes and files:**
  - hidden from guests by the app;
  - also by a restrictive RLS policy (`guest_internal`) on comments, attachments and activity.
- **Files:**
  - private disk (object storage in production);
  - extension allow-list and 25 MB limit;
  - opened through 5-minute signed links, either the bucket's signed URL or our signed route for local storage;
  - always served as `attachment` with `nosniff`.

**Sharing with guests**

- **Existing guests:** jobs are shared with them through `Identity\Contracts\AccessGrants` (`work.job` grants), with `Rls::guestAware()` on all job tables.
- **New people:** an email address creates a guest invitation through `Identity\Contracts\Invitations`, and `work_job_guest_invitations` remembers the job. When Identity emits `InvitationAccepted`, the Work listener shares the job inside the same transaction.

**Views**

- **List:** cursor-paged; sort by activity, due date, priority or creation.
- **Board:** columns by status for one job type, or by category across types; drag to change status, with a keyboard alternative on the job.
- **Timeline:** jobs whose start or due date falls in a 6-week window.
- **Saved views:** personal, shared with a company (`work.view.share`), or with the group (group-level role).
- **Phone:** the phone's "My work" uses `owner=me&open=1&sort=due`.

## Consequences

- Workflows (Sprint 11+), time targets and escalation build on the job events and status categories. They don't change the job table.
- Real-time updates on screen and push notifications arrive with Sprint 9. Until then, assignment and mention notifications are emails (queued).
- Large boards are capped at 50 cards per column (1,000 jobs scanned). Saved filters keep boards focused, and pagination per column can come later if pilots need it.
