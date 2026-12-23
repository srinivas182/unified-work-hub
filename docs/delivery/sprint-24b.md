# Sprint 24B: Timesheets

- **Goal:** Log time on jobs with the least effort: a timer on the phone or web, a weekly grid, and one press to send the week for approval.
- **Status:** Done.
- **Done when:** A technician taps Start on a job on the phone, stops it later, adds forgotten time with a note; at the end of the week fixes hours in the grid and sends it; the supervisor sees who hasn't sent, reminds them, and approves in Approvals.

Competitor review: [sprint-24b](competitor-reviews/sprint-24b-timesheets.md). Previews: [previews/sprint-24b](previews/sprint-24b/). Decision: [ADR-0055](../adr/0055-timesheets.md).

## Leader review (summary)

| Leaders do                                                                                                                     | Their gap                                                                                                                                                      | We built                                                                                                                                                                                                               |
| ------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Harvest, Clockify, Toggl, QuickBooks Time, Connecteam, Jibble: one-click timers, weekly grids, billable rates, approvals, GPS. | Separate per-seat tools (QuickBooks Time from ~$20/user/month); phone apps weaker than the web; forgotten timers; one approval level; heavy location tracking. | Timer on jobs everywhere with a running bar; forgotten-timer check; a grid that reads "1:30/1.5/90m"; billable by client; approval through the group's own multi-step rules; team view with reminders; no GPS (POPIA). |

## Delivered

- **API:** the `Time` module: entries and weekly sheets (RLS); timer start/stop with one running per person and a forgotten-timer check; grid cells, billable per row, phone entries, edit and delete; week with rows, totals and last week's jobs; send for approval (locked), approved or sent back from Approvals with email and push; team week and reminders; time per job; `TimesheetApproved` event; seven assistant actions; `timesheet` approval subject.
- **Web:** Timesheet page (timer bar, weekly grid, week switcher, send for approval, Team tab with reminders); a running-timer bar on every page; a Time card with one-tap timer on every job page.
- **Phone:** Timesheet in More: one tap starts a timer on any of my jobs or general time, Stop (with "when did you stop?" for a forgotten timer), add forgotten time with a note.

## Verified

- **API:** 6 feature tests: timer switching and billable defaults; forgotten timer; grid replace, clear and refusals with last week's suggestions; send, lock, send back, re-send and approve (event); team view and reminders only to unsent people; company and workspace isolation (cross-tenant). Full suite 550 passed; PHPStan level 8 clean.
- **Web:** 4 page tests (typing hours, sending and locking, forgotten timer, team reminder) and 3 unit tests for reading hours. **Phone:** 3 unit tests.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** starting time is one tap from the job you're already on, a forgotten timer can't silently create a 27-hour day, and the grid reads hours the way people write them. Approval uses the rules the group already has.
- **Not 10:** public holidays aren't marked in the grid yet, the phone can't edit a past day (the web can), and rates per person arrive in 24C.
