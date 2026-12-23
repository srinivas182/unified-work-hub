# ADR-0055: Timesheets: timer, weekly grid and weekly approval

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 24B

## Context

To know where time goes (and to bill it in 24C), people need to log hours against jobs with as little effort as possible: a timer on the phone in the field, a grid on the web at the end of the week. Leaders (Harvest, Clockify, Toggl, QuickBooks Time, Connecteam, Jibble) offer timers, weekly grids and approvals, but are separate per-seat tools (QuickBooks Time from about $20 per user per month), their phone apps are weaker than the web, forgotten timers produce wrong hours, and some allow only one approval level.

## Decision

1. **A new `Time` module** (`time_entries`, `time_sheets`), company-scoped with RLS. It reads jobs through `Work\Contracts\Jobs` (now with the job's client), asks `Approvals` for decisions and publishes `TimesheetApproved`.
2. **Entries:** minutes on a job (or general time) on a day, with a note, billable or not, from a `timer`, the `grid` or the `phone`. Time on a job for a client is billable by default; a row's switch changes it for the week.
3. **Timer:** one running timer per person (a unique partial index). Starting another stops the first and says so. A timer running over 10 hours is treated as forgotten: starting another is refused and stopping asks when you stopped. Every page shows a small bar while a timer runs.
4. **Weekly grid:** weeks run Monday to Sunday in South African time. A cell takes "1:30", "1.5", "90m" or "2h"; saving a cell replaces what was logged there (notes kept), 0 clears it. Days that haven't happened yet, more than 24 hours in a day and jobs from another company are refused. Next week suggests last week's jobs as rows.
5. **Approval through Approvals:** "Send for approval" asks with subject type `timesheet`, so the group's approval rules (amount-free, multi-step) decide who approves. A sent week is locked; "not approved" sends it back (unlocked) with the approver's comment in Approvals; approval publishes `TimesheetApproved` for costing and billing in 24C. The person is told by email and push either way.
6. **Team view** (`time.team.view`): everyone who can be assigned work in the company, hours per day, billable hours and where their week is, with a reminder to the ones who haven't sent (never to people outside the company).
7. **No GPS or location.** POPIA's minimum-data rule: we don't need where people are to know how long they worked on a job. A site check-in may come later as an opt-in.
8. **Actions** for the assistants in `module.json`: start, stop, log, my week, send week, team week, remind.

## Consequences

- Hours live beside the jobs, so cost (24C) and invoices need no import.
- Editing a sent week needs the approver to send it back; this keeps approved hours trustworthy.
- Overtime rules, rates and payroll exports come with payroll (Sprint 27+); rates per person arrive in 24C.
