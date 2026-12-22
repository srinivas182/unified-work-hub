# Sprint 7: Jobs and tasks

- **Weeks:** 13–14
- **Goal:** Every piece of work gets an owner and a deadline.
- **Status:** Engineering complete, awaiting review.
- **Done when:** Staff create and update jobs on web and phone; supervisors see their team's board.

Decisions: [ADR-0022](../adr/0022-jobs-and-tasks.md). Competitor review: [sprint-07-jobs](competitor-reviews/sprint-07-jobs.md).

## Sub-sprints

| #   | Subject      | Delivered                                                                                                                                                                                                     |
| --- | ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 7.1 | Jobs         | Work module; jobs with per-company numbers, owner, deadline, status, priority, dates and history; job types and statuses as data; watchers; domain events; audit; permissions and defaults; `People` contract |
| 7.2 | Conversation | Comments with mentions (notify and watch), 15-minute edits, internal notes (app and RLS), private files with signed links                                                                                     |
| 7.3 | Views        | List, board (drag and drop) and timeline on the web; filters; saved views (personal, company, group); My work                                                                                                 |
| 7.4 | Mobile       | My work (unfinished jobs by deadline), job screen with one-tap status and comments                                                                                                                            |
| 7.5 | Guests       | Share with existing guests (grants), or invite by email (`Invitations` contract plus `InvitationAccepted` listener); clients read and reply; suppliers move jobs along                                        |

## Verified

- **API:** 253 tests. New tests cover:
  - numbering per company, status changes and events, closing and reopening;
  - assignment within the company, with notifications;
  - staff vs supervisor rights, and the "see own jobs" role;
  - filters, board by category and status, archive, job types (validation, statuses in use, renames);
  - saved views, assignable people, cross-group isolation (including raw SQL);
  - mentions (only visible people), editing windows, private files with signed and expiring links;
  - guest sharing (only the shared job, no internal notes even by raw SQL, unsharing), supplier limits, invite-by-email and accept, sharing permission.
- **Web:** 30 tests (filters, mentions, list and board, status change and mention picker, guest view). **Mobile:** 20 tests. Turbo tasks green.

## Carried forward

- **Sprint 8:** email to job, linked both ways.
- **Sprint 9:** live updates and push notifications.
- **Sprint 11:** job templates, checklists, time targets.
