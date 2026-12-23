# ADR-0064: Leave requests, approvals and who's away

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 26B

## Context

26A gave everyone correct balances. 26B lets people ask for leave, managers decide, and everyone see who's away. Leaders: Timetastic approves from Slack or Teams and has "max off at once" rules; Deputy keeps leave limits for its Pro plan; PaySpace's Pacey takes leave applications on WhatsApp, but manager approval on WhatsApp only in its top editions; Vacation Tracker shows the approver the balance and who else is off; SimplePay sends cancellations back through approval. Gaps: approvals live outside the work (no hand-over of tasks, assign lists don't know who's away), limits and chat approval sit behind higher plans, clashes are found after approving, and the calendar doesn't show leave next to jobs.

## Decision

1. **Ask** (`POST leave/requests`): type, dates, half days, an optional reason, an optional cover person and "give them my tasks", an optional sick note (photo or PDF, 8 MB, private disk, signed 5-minute link). Refused with a plain reason when every day is off, over the balance, overlapping other leave, or the cover is not in the company. People who manage leave can record leave for someone, approved at once.
2. **Decide through Approvals** (no second inbox): `ApprovalRequests::askFor` gains named approvers, so the person's manager is a "Manager" step that escalates to HR and the owner on the company's time target, unless the company has its own rule for leave. The approval title reads like a sentence ("Leave: Thabo Khumalo, Mon 11 Jan – Fri 15 Jan (5 days, annual leave)") and its details list who else is away and the company limit, so it reads the same on the web, the phone and WhatsApp approvals. A reason is required to say no.
3. **On approval:** an all-day "away" block on the person's calendar (pushed to Google or Outlook; changed only on the Leave page), the person and their cover are told, and with hand-over their open tasks due in the period move to the cover (`Jobs::coverWhileAway`). Cancelling withdraws a waiting approval or takes approved future leave off the calendar.
4. **Who's away:** a month grid per team (solid approved, striped waiting, shaded weekends, holidays and company days off), and assign lists everywhere say "(away, back Mon 11 Jan)". A company limit ("most people away at once") warns before approving; it does not block, because the manager decides.
5. **WhatsApp:** a staff member's work number sending "leave" or "balance" gets their balances and a link to ask; full chat-based asking comes with My Buddy (Sprint 47B).
6. Module actions: `leave.ask`, `leave.cancel`, `leave.whos-away`.

## Consequences

- One approval path for all modules; leave inherits time targets, escalation, bulk approve on the phone and the audit trail.
- Calendar, Work and Staff are reached only through contracts (`AwayTime`, `Jobs`, `StaffDirectory`).
- Sick notes are health information: private storage, short signed links, visible only to the person and people who manage leave.
