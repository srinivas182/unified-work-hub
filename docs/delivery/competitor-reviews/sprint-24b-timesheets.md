# Competitor review: timesheets (Sprint 24B)

| Product            | What they do                                                         | Gap for our customers                                                                                    |
| ------------------ | -------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Harvest            | One-click timer, weekly timesheet, billable rates, invoicing.        | No idle detection, kiosk or GPS; separate from jobs; priced per seat in dollars.                         |
| Clockify           | Free timer and weekly grid, billable rates, approvals on paid plans. | Phone app often described as slow; useful features behind upsells; admin mostly on the web.              |
| Toggl Track        | Simple timer, reminders, calendar view.                              | Project tracking only; no link to service jobs, approvals or purchases.                                  |
| QuickBooks Time    | GPS and geofencing, job costing, approvals, payroll export.          | From about $20 per user per month; single approval level; heavy on battery and location data.            |
| Connecteam, Jibble | Field clock-in with GPS, kiosks, payroll-ready timesheets.           | Shift and attendance first rather than time on jobs; no offline mode (Connecteam); admin tools web-only. |

## What we built instead

- Timer on the job page, the phone and the timesheet, with a bar on every page while it runs; starting another job switches the timer and says so.
- A forgotten timer (over 10 hours) asks when you stopped instead of saving a 27-hour day.
- A weekly grid that reads "1:30", "1.5" or "90m", refuses future days and 24+ hour days, and suggests last week's jobs.
- Client work billable by default; one switch per row.
- Weekly approval through the group's own approval rules (any number of steps), locked once sent; sent back with a comment.
- Team view with "Nothing logged" and a reminder button; no GPS tracking (POPIA minimum data).
