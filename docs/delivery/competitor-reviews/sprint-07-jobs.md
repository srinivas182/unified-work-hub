# Competitor review: jobs and tasks

**Sprint:** 7 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one sub-sprint per subject (see `sprint-07.md`). Based on vendors' help pages, not hands-on trials.

## 7.1 Jobs, owners, deadlines, statuses

|                          | What they do                                                                                                                     | Gap we can close                                                                                       |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| **Bitrix24**             | Four task roles: creator, assignee, participants (help) and observers (follow). Templates for recurring work. Default deadlines. | One owner (clear accountability) plus watchers; templates come with workflows (Sprint 11).             |
| **Odoo**                 | Kanban stages per project (no defaults; you create them). Followers are notified of changes.                                     | Sensible starting statuses for every group; status categories so boards and reports work across types. |
| **monday.com**           | Items on boards; status columns per board.                                                                                       | Job numbers per company (EKA-42) across a group, so people can quote them on the phone or WhatsApp.    |
| **Zoho (Projects/Desk)** | Separate apps for projects and tickets.                                                                                          | One job model for tickets, projects and site visits; the type decides statuses.                        |

**What we did:**

- Jobs with owner, deadline, status, priority, dates, history and domain events.
- Job types and statuses as data, per group or company.
- Status categories (open, active, done, cancelled).

## 7.2 Comments, mentions, files

|                | What they do                                                    | Gap we can close                                                                                       |
| -------------- | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| **Bitrix24**   | Task chat; observers muted by default; files synced with Drive. | Internal notes enforced by the database, not only hidden in the screen.                                |
| **Odoo**       | "Chatter" with followers; note vs message.                      | Mentions notify only people who can see the comment, so no leaking a client's job to the wrong person. |
| **monday.com** | Updates with @mentions and files.                               | Files open through short-lived signed links, always as downloads.                                      |

**What we did:**

- Comments with @mentions (notify and watch).
- 15-minute edits.
- Internal notes.
- Private files with 5-minute links.

## 7.3 List, board and timeline

|                | What they do                                                                       | Gap we can close                                                                                                        |
| -------------- | ---------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24**   | List, deadline, planner, calendar and Gantt; kanban stages each person can set up. | Saved views per person, company or group, so the group can give every company the same board without locking people in. |
| **Odoo**       | Kanban, list, Gantt, calendar.                                                     | Board by status for one type, or by category across all types and companies.                                            |
| **monday.com** | Many views per board.                                                              | The same filters drive list, board, timeline and saved views.                                                           |

**What we did:**

- List (cursor-paged, sortable), board (drag and drop) and timeline.
- Filters for mine, overdue, today, this week, priority, type, company and text.
- Saved views.

## 7.4 Mobile

|              | What they do                 | Gap we can close                                                                                              |
| ------------ | ---------------------------- | ------------------------------------------------------------------------------------------------------------- |
| **All four** | Mobile apps with task lists. | "My work" opens on unfinished jobs by deadline. Status in one tap with large targets. Mentions read as names. |

## 7.5 Guests on a job

|                | What they do                                                           | Gap we can close                                                                         |
| -------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| **monday.com** | Guests on shareable boards.                                            | Share one job, not a board.                                                              |
| **Odoo**       | Portal users see tasks they follow; often needs access-rights changes. | Works out of the box. New clients are invited by email and see the job when they accept. |
| **Bitrix24**   | Extranet groups.                                                       | Suppliers can move a shared job along; clients can only read and reply.                  |

## Recommendations carried forward

- **Sprint 8 (inbox):** an email becomes a job with one tap, linked both ways; replies from the job.
- **Sprint 9:** live updates on the board and the job; push notifications for assignment and mentions.
- **Sprint 11 (workflows):** job templates and checklists; time targets and escalation using status categories.
- **Later:** per-column paging on very large boards; custom fields defined per job type (the column is ready).
