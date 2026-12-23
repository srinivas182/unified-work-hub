# ADR-0059: Clients follow their tickets: help page, private link, replies the way they wrote, one-tap ratings

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 25B

## Context

25A put tickets on a board. Clients now need a way in, to follow and answer, and to tell us how we did. Leaders (Zendesk, Freshdesk, Zoho Desk) offer a customer portal with sign-in, CSAT after solving by email or messaging, and WhatsApp channels, but sign-in is friction for occasional clients, email surveys get low response (WhatsApp asks do several times better), and Zendesk's messaging CSAT doesn't support WhatsApp buttons (clients must type a reply).

## Decision

1. **Public help page per company** (`/help/{company}`) when its desk is on: what's wrong, details, name, email, optional cell. A hidden field catches bots; the form is rate-limited. The answer is the same whether or not the person is a client. The ticket opens unassigned with channel `portal`, and the person gets a **private link by email (no password)**, valid 90 days.
2. **Private link** (`desk_client_links`, hash only, scoped to the requester's email or phone in that company): their requests in plain status words (Received, We're working on it, Waiting for your answer, Fixed), the conversation, and a box to answer. Answering a ticket waiting on them starts its clock again; writing on a fixed one opens it again. The owner is told.
3. **Replies go back the way the client wrote in.** The Inbox's "Make a support ticket" (email or WhatsApp) opens a ticket through `Desk\Contracts\Tickets`; staff replies on it go through `Inbox\Contracts\ClientMessages` into that conversation. Otherwise replies are emailed with the private link. The first reply moves a new ticket to "Working on it" (its reply clock stops). Messages are kept on the ticket (`desk_messages`).
4. **One-tap rating when fixed:** WhatsApp buttons (Good / Okay / Not good, template `uwh_ticket_fixed` outside the 24-hour window) when we have their cell, and an email with three buttons that save the rating on arrival (`?rate=`). Only the number the ticket was asked from can rate by WhatsApp. "Not good" tells the owner and asks what went wrong. The board shows the share of good ratings over 30 days.
5. **Dependency cycle avoided:** Desk looks up the Inbox's messenger when needed (the Inbox depends on Desk's contract to open tickets).

## Consequences

- Clients never need an account; companies get a link to put on their website and email signatures.
- Later WhatsApp or email messages from the client still arrive in the Inbox conversation linked to the ticket; showing them in the ticket's thread too comes with the Inbox–desk merge in 25C.
- The `uwh_ticket_fixed` template needs Meta approval like the other templates; inside the 24-hour window buttons work without it.
