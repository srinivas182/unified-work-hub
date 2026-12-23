# ADR-0060: Help articles drafted from fixed tickets, checked by a person, shown before clients ask

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 25C

## Context

25A and 25B put tickets on a board and gave clients a help page. The same questions keep coming back, and the answer already sits in fixed tickets. Leaders turn tickets into knowledge: Zendesk's Knowledge Builder scans solved tickets to propose articles and its Auto Knowledge Base app drafts them; Freshdesk's Freddy has an article generator. These are paid add-ons or marketplace apps, generative drafts can invent steps (hallucination rates of a few percent even when grounded), and drafts built from raw tickets can carry a client's name, email or number into a public article.

## Decision

1. **Articles live in the desk** (`desk_articles`, company-scoped with RLS): title, one-line summary, body in simple markdown (headings, numbered steps, bullets; shown as text, never HTML), status `draft` → `published` → `archived`, the tickets it came from, views and helpful votes. A GIN full-text index serves search.
2. **Draft from a fixed ticket, on demand.** "Turn this fix into a help article" on a fixed ticket sends the problem, the client's messages and our replies to the AI **after redaction** (emails, South African phone numbers, 13-digit ID-like numbers and the names we know of the requester and staff are replaced). A ticket with no staff reply can't be drafted (nothing to learn from). One article per ticket; pressing again opens it. If the AI isn't available, a plain draft from our replies is made instead.
3. **AI drafts, a person publishes** (ADR-0011). Drafts carry "Drafted by AI from EKA-68"; publishing needs the new permission `desk.article.publish` (supervisors and owners). The editor shows the client's view beside the text. Publishing and taking down are audited (`desk.article.drafted`, `.published`, `.archived`).
4. **Answers before asking.** The public help page shows popular published articles, a search box, and suggestions that match as the client types their problem. Each article asks "Did this fix it?"; "No" leads straight back to asking for help. Votes and views are counted, never who voted.
5. **Suggested on tickets.** An open ticket lists published articles that match its title, with "Send it to the client", which replies with the article's link through the ticket's own channel (25B).
6. Search matches any of the words a client types (so "wifi driver" finds "Wi-Fi … driver") and the title, best-voted first.

## Consequences

- No add-on or extra app: articles come from the work already done, and personal details are taken out before the AI sees anything.
- Drafting is a button on each fixed ticket, not a background scan of 90 days of tickets; a "tickets that keep coming back" suggestion list can come later.
- Later client messages on WhatsApp or email still show in the Inbox conversation linked to the ticket rather than in its thread (noted in ADR-0059); that merge stays on the backlog.
- Articles are text only for now: no pictures or video.
