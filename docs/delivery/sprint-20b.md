# Sprint 20B: Work you can see

- **Goal:** People see their work as boards, checklists, calendars and charts, not lines of text.
- **Status:** Done.
- **Done when:** Jobs open as a board with progress, jobs have checklists, My work shows tasks and a date board, the calendar has month and day views with drag, the inbox shows faces and quick actions, and dashboards have charts.

Decisions: [ADR-0037](../adr/0037-tasks-in-jobs-and-visual-work.md). Competitor review: [sprint-20b](competitor-reviews/sprint-20b-visual-work.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Previews: [previews/sprint-20b](previews/sprint-20b/).

## Sub-sprints

| #     | Subject            | Delivered                                                                                                                                                                                                                          |
| ----- | ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20B.1 | Board and list     | Board first; cards with a priority edge, face, due chip and checklist progress; drop highlight and a keyboard "Move to" menu. List with edit-many (give to me, priority, move) and a toolbar.                                      |
| 20B.2 | Tasks and My work  | Tasks inside jobs (owner, due date, order, tick off, progress). Workflows add tasks instead of jobs. My work: my tasks first, then a late/today/this week/later board. Phone: checklist with offline ticking, My tasks on My work. |
| 20B.3 | Calendar and inbox | Month, week and day views; drag an event to another day or hour. Inbox rows with faces, channel, latest words, and one-click give to me, make a job and close.                                                                     |
| 20B.4 | Dashboards         | 14-day trend chart (new and finished), bars per company and per person, tiles each person chooses and keeps.                                                                                                                       |

## Verified

- **API:** tasks (add, give, tick off by the person it's for, reorder, remove, no other company or group); workflow task steps add a checklist task and continue when it's ticked off; edit-many skips jobs you can't change; trend per day in South African dates; chosen tiles kept and unknown ones refused; query counts flat for the board, a job, My tasks and the inbox as data grows.
- **Web:** board first with faces and late chips; edit-many from the list; checklist add and tick; month view and drag to move; inbox faces and one-click take.
- **Phone app:** ticking a task off with no signal is saved, queued and sent later.
- Fixed an old flaky test: two messages in the same second now keep their order.

## Personal data (POPIA)

No new personal data. Tasks hold work titles and who does them, under the same retention as jobs. Chosen tiles are a personal preference.

## Previews

The phone app preview is a drawing of its layout in the app's colours, not a device screenshot. The other previews are the real web app with sample data.
