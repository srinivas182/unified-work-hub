# ADR-0025: Calendar, documents and e-signature v1

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 10 puts dates and documents in the same place as the work. Done when: a site visit booked on a job shows in the technician's Outlook or Google calendar, the job's deadline shows there too, and the client signs the quote online with a trail that will stand up.

The competitor review ([sprint-10-calendar-documents](../delivery/competitor-reviews/sprint-10-calendar-documents.md)) found:

- **Calendars:** Zoho, Odoo and Bitrix24 all sync, but usually per user, often one way, and rarely tie a visit to a job's history.
- **Documents:** e-signature is an add-on (Zoho Sign, Odoo Sign, Bitrix24 Sign) with separate pricing and a separate place to look.
- **South Africa:** an ordinary electronic signature is valid for most commercial agreements under the Electronic Communications and Transactions Act (ECTA), provided the signer can be identified and the record kept intact.

## Decision

### Calendar module

- **One calendar, people-centred.** `calendar_events` holds site visits, meetings and other entries, each with an organiser, attendees (`uuid[]`), an optional job and notes. Company-scoped with group-wide rows, with RLS.
- **Who sees what.** Organiser and attendees always; anyone with `calendar.event.view` for that company. Entries copied in from Outlook or Google show to colleagues only as **Busy**.
- **Jobs stay the source of deadlines.** Calendar reads them through the Work module's `Jobs` contract (`deadlines`, `deadlinesOwnedBy`); there is no copy to go stale. Booking, moving or cancelling a visit writes a line in the job history through `Jobs::note` and raises `VisitScheduled`.
- **Two-way sync per person.** Each person connects Microsoft 365 (Graph `calendarView/delta`) or Google (`syncToken`). Tokens are encrypted and own-only by RLS. Hub entries are pushed with a fingerprint so echoes are ignored; outside entries come in as busy blocks; deadlines are optionally pushed as all-day entries. Sync runs every 5 minutes (`calendar:sync`) and right after a change. A refused token marks the connection "needs reconnecting" instead of failing silently.
- **OAuth shared.** The relay and token code from the Inbox module moved to `App\Support\OAuth` and is used by both modules.

### Documents module

- **Documents live on jobs.** Made from a template (Markdown with merge fields such as `{{client.name}}`, values escaped) or uploaded as a PDF (checked to start with `%PDF-`). Templates can be per company or group-wide.
- **PDFs with dompdf**, remote resources off, company branding applied.
- **E-signature v1 (ordinary electronic signature):**
  - signers get a single-use link valid for 14 days;
  - before signing they confirm a 6-digit code emailed to them (10 minutes, 5 per hour, stored as a keyed hash);
  - they type their name, may draw a signature, and agree to sign electronically;
  - every step is written to `doc_events`, which a database trigger makes append-only;
  - when everyone has signed, the signed PDF and a certificate (signers, times, IP addresses, SHA-256 fingerprints of the original and signed files) are stored and emailed to everyone, and the job history notes it.
- **Advanced electronic signatures** (accredited under ECTA section 13) are out of scope; documents that legally need one (for example some property deeds) should not use v1. A provider integration can be added later behind the same signing contract.

## Consequences

- Visits and deadlines reach people in the calendar they already use, without a separate add-on.
- E-signature is included, with a trail kept in the same database as the job.
- Sync is polling (5 minutes). Push subscriptions from Microsoft and Google can replace it later.
- New operators to list: Microsoft and Google (calendars).
