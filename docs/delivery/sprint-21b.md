# Sprint 21B: One page per client

- **Goal:** Everything about a client in one place, so anyone in the group can pick up where someone else left off.
- **Status:** Done.
- **Done when:** A client's emails, WhatsApps, jobs and the calls and visits people log show on one timeline, and a client can be kept to the companies that serve them.

Decisions: [ADR-0044](../adr/0044-client-page-and-timeline.md). Competitor review: [sprint-21b](competitor-reviews/sprint-21b-client-page.md). Previews: [previews/sprint-21b](previews/sprint-21b/).

## Leader review (summary)

| Leaders do                                                                                                                                                                    | Their gap                                                                                                            | We built                                                                                                                                                            |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| HubSpot, Zoho and Bitrix24: a record with an activity timeline, with calls and notes logged through forms. Pipedrive: a focused history feed. Odoo: chatter under the record. | WhatsApp is an add-on, jobs live in another app, logging takes several fields, and nothing is shared across a group. | One timeline with WhatsApp and jobs, logging in one line, warmth for the last contact, the people at the client with a main contact, and a share switch per client. |

## Delivered

- **API:**
  - client contacts (one main contact);
  - logging notes, calls, visits and meetings (only the writer can remove an entry);
  - the client page with timeline and counts;
  - a timeline contract for other modules, with the inbox adding emails and WhatsApps;
  - jobs linked to clients, automatically when made from an email;
  - a share switch per client.
- **Web:**
  - the client page: header with Email, Call, WhatsApp and New job; tiles; the log box; a timeline grouped by day with filters; and the People panel;
  - client list rows open the page.

## Verified

- **API:** 454 tests, including:
  - the timeline (email, jobs, call);
  - email-made jobs linked by sender;
  - an unknown client refused on a job;
  - contacts and the main contact;
  - only managers changing contacts;
  - only the writer removing a note;
  - sharing per company;
  - isolation between workspaces.
- **Web:** 104 tests (warmth and "days ago" in words, timeline filters, logging a visit).

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** it does more than the leaders' records (WhatsApp, jobs, group sharing) in fewer clicks.
- **Not 10:** quotes and money join in Sprint 22, duplicate clients can't be merged yet, and the phone version comes in 21E.
