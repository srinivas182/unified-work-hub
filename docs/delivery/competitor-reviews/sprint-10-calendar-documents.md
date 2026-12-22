# Competitor review: calendar, documents and e-signature

**Sprint:** 10 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-10.md`). Based on the vendors' help pages and public comparisons, not hands-on trials.

## 10.1 Calendar and site visits

|                                    | What they do                                                        | Gap we can close                                                                                         |
| ---------------------------------- | ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| **Odoo (Field Service, Calendar)** | Field service tasks on a planning view; calendar is a separate app. | A site visit is booked from the job, shows in the calendar, and writes itself into the job history.      |
| **monday.com**                     | Calendar view of a board's date column.                             | Real attendees and times, with notes, not just a date cell.                                              |
| **Bitrix24**                       | Calendar per user and per group, linked to tasks.                   | Colleagues' private appointments show as "Busy" only, so you can plan without seeing their private life. |

## 10.2 Deadlines in calendars

|          | What they do                                  | Gap we can close                                                                                                          |
| -------- | --------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| **Most** | Task due dates in the built-in calendar only. | Job deadlines appear in your own Outlook or Google calendar if you choose, read live from the job so they never go stale. |

## 10.3 Two-way Outlook and Google sync

|                         | What they do                                    | Gap we can close                                                                                    |
| ----------------------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| **Zoho Calendar / CRM** | Sync per user; some modules are one way.        | Two-way for everyone, with outside appointments brought in as busy time to prevent double bookings. |
| **Odoo**                | Two-way sync, set up by an admin with API keys. | Each person connects with one click; broken connections say "reconnect" clearly.                    |

## 10.4 Documents and e-signature

|                                           | What they do                                        | Gap we can close                                                                                                                               |
| ----------------------------------------- | --------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| **Zoho Sign / Odoo Sign / Bitrix24 Sign** | Separate apps, often paid per envelope or per user. | Included, on the job, with templates filled from the job and client.                                                                           |
| **DocuSign (reference)**                  | Strong trail and certificate; priced in US dollars. | A trail that can't be edited, a certificate with file fingerprints, and an emailed code: enough for ordinary ECTA signatures, in rand pricing. |

## Recommendations taken into the build

- Book from the job, not from a separate calendar app.
- Busy, not details, for colleagues.
- Templates per company or for the whole group; each company can still brand its own.
- Clear limits: say plainly when a document needs an advanced signature instead.
