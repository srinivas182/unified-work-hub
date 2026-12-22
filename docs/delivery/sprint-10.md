# Sprint 10: Calendar and documents

- **Weeks:** 19–20
- **Goal:** Dates and documents in the same place as the work.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A site visit booked on a job shows in the technician's calendar, the job's deadline shows there too, and the client signs the quote online.

Decisions: [ADR-0025](../adr/0025-calendar-documents-e-signature.md). Competitor review: [sprint-10-calendar-documents](competitor-reviews/sprint-10-calendar-documents.md).

## Sub-sprints

| #    | Subject                   | Delivered                                                                                                                                                   |
| ---- | ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 10.1 | Calendar and visits       | Calendar module: site visits, meetings, attendees, notes, linked to jobs. Job history lines; `VisitScheduled` event; "You were booked" email and push. RLS. |
| 10.2 | Deadlines                 | Jobs contract `deadlines` / `deadlinesOwnedBy`; deadlines shown in the week view and optionally pushed to your own calendar.                                |
| 10.3 | Two-way sync              | Microsoft Graph and Google Calendar connections per person (shared `Support\OAuth`). Push hub entries; pull outside entries as busy time; reconnect state.  |
| 10.4 | Documents and e-signature | Documents module: templates with merge fields, PDF upload, branded PDFs, signing links, emailed codes, append-only trail, signed copy and certificate.      |
| 10.5 | Screens                   | Web: Calendar week view and booking, Calendar settings, Visits and Documents on the job page, Templates, public signing page. Phone: My schedule.           |

## Verified

- **API:** 310 tests (PHPStan level 8, Pint). New tests cover booking, visibility and busy blocks, sync echoes and reconnect, templates and escaping, the signing flow, codes and limits, and the append-only trail.
- **Web:** 40 tests. **Mobile:** 26 tests. **Edge:** 12 tests. 28 Turbo tasks green.

## Needed before go-live

- Register the calendar redirect address and scopes on the Microsoft and Google apps (see [production](../operations/production.md)).

## Carried forward

- **Sprint 11:** approvals (by amount, type or company).
- **Later:** calendar push subscriptions instead of polling; advanced (accredited) signatures through a provider; document versions.
