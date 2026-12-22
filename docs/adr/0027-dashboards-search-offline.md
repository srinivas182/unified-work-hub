# ADR-0027: Dashboards, search, morning summary and offline jobs

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 12: everyone sees what matters, and the full journey works end to end (Milestone M2). The competitor review ([sprint-12-dashboards-search-offline](../delivery/competitor-reviews/sprint-12-dashboards-search-offline.md)) found dashboards that must be built by hand, search split per app, and weak offline support for field staff.

## Decision

### Home module (dashboards, search, morning summary)

- **Built only from published figures.** Each module publishes a small read-only contract for what it owns: Work `Jobs::stats/list/search`, Targets `TimeTargets::overview`, Approvals `ApprovalsOverview`, Inbox `InboxOverview`, Documents `DocumentsOverview`. Every figure applies the signed-in person's own access, so a dashboard can never show more than its viewer may see. Home owns no copies of anyone's data.
- **Four dashboards, chosen by permission:** My day (everyone on staff), Team (`home.dashboard.team`), Company (`home.dashboard.company`) and Group (`home.dashboard.group`, group-wide). Roles can be customised, so a group can give a coordinator the team view without making them an admin. The group view lists every company side by side, with a company filter (Sprint 4 review).
- **One search box** for jobs (reference or title), messages (subject, contact, message text) and documents (title). Guests only ever search their own jobs. Trigram indexes keep "contains" searches fast.
- **Morning summary** on weekdays at the hour each person picks: a few lines from their own dashboards (due today, late, waiting for approval, and the company or group picture for owners). By WhatsApp from the group's number (inside the 24-hour window as text, otherwise the template `uwh_morning_summary`), or by email. It is built at send time, as that person, and never stored. Choices are private by row-level security.

### Offline jobs on the phone, v1

- The phone keeps "My work" and the details and statuses of up to 30 open jobs.
- Status changes and comments made offline wait in an outbox and are sent in order when back online. Comments carry the phone's own id (`client_ref`) so a resend after a lost reply adds them once (server-side idempotency, unique per job). For status, the last change sent wins; the history keeps both.
- Items the server refuses (no longer allowed) are dropped and the person is told; server errors and no signal leave the outbox untouched.
- Everything saved is forgotten on sign-out.

### Hardening found in the review

- A WhatsApp job update that Meta refuses (expired token, outage) no longer blocks the job change: the listener now catches every error, not only our own problem details.
- A job's time target now follows priority changes (`JobPriorityChanged`), keeping the time already used.
- Once over time, a clock's due time stays in the past (it was being moved to "now").

## Consequences

- New modules add a contract for their figures to appear on dashboards.
- Each group creates the `uwh_morning_summary` WhatsApp template once; until approved, summaries outside the window go by email.
- Offline v1 covers status and comments; photos and forms offline come with custom forms (Sprint 15) and field service later.
