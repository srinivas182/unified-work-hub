# Sprint 25B: Client portal, WhatsApp and ratings

- **Goal:** Clients ask for help and follow their requests without an account; staff answer them the way they wrote in; clients rate the fix in one tap.
- **Status:** Done.
- **Done when:** A client logs a ticket on the help page and gets a private link; staff answer and the client replies; the ticket is fixed within target; the client taps "Good" on WhatsApp or in the email (Sprint 25 "done when", client part).

Competitor review: [sprint-25b](competitor-reviews/sprint-25b-client-portal.md). Previews: [previews/sprint-25b](previews/sprint-25b/). Decision: [ADR-0059](../adr/0059-client-portal-and-ratings.md).

## Leader review (summary)

| Leaders do                                                                                          | Their gap                                                                                                                       | We built                                                                                                                                                                                          |
| --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Zendesk, Freshdesk, Zoho Desk: customer portals, CSAT by email/messaging/portal, WhatsApp channels. | Client sign-in friction; email surveys get 2–5% response; Zendesk's WhatsApp CSAT has no buttons; WhatsApp often a paid add-on. | Help page and private link with no account; replies by the client's own channel; one-tap WhatsApp and email ratings that save on tap; "not good" alerts the owner; answers restart paused clocks. |

## Delivered

- **API:** public help page and request form (bot field, rate limit, same answer for everyone); private client links (hash only, 90 days); the client's requests, conversation, reply (restarts a waiting ticket, opens a fixed one) and rating; staff replies through the Inbox conversation or by email, first reply stops the reply clock; ratings asked when fixed by WhatsApp buttons and email buttons; WhatsApp presses rate only from the asking number; "not good" and client replies tell the owner; 30-day happiness on the board; the Inbox's "Make a support ticket" (`Desk\Contracts\Tickets`).
- **Web:** Get help page, the client's requests and request page (one-tap rating from the email, comment, answer); the conversation and "Answer the client (by WhatsApp/email)" on the ticket; happiness and "Copy the help page link" on the board; "Make a support ticket" in the Inbox.

## Verified

- **API:** 5 feature tests: help page off and on, bot field, private link emailed, ticket unassigned on the portal channel; conversation both ways, first reply stops the reply clock, the client's answer restarts the clock and tells the owner, no rating before it's fixed; rating asked by email (three buttons) and WhatsApp (template, three buttons), a press from another number ignored, "not good" alerts the owner, changing the rating with a comment, happiness on the board; replies through the WhatsApp conversation; links limited to their own requester and workspace (cross-tenant). Full suite 568 passed; PHPStan level 8 clean.
- **Web:** 5 tests: sending a request; an unavailable page; one-tap rating from the email then a comment; answering by WhatsApp; inbox and desk tests updated.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** no accounts for clients, answers arrive where they wrote, and rating is one tap on WhatsApp or in the email: the shortest path to real feedback.
- **Not 10:** later WhatsApp or email messages from the client show in the Inbox conversation rather than the ticket's thread (25C), and clients can't attach photos on the help page yet.
