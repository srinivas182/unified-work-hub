# Sprint 25C: Help articles

- **Goal:** Fixed tickets become answers clients find on their own, without personal details and without anything going public unchecked.
- **Status:** Done.
- **Done when:** A fixed ticket is turned into an AI draft without names or numbers; a supervisor checks and publishes it; a client finds it on the help page by typing their problem, and staff can send it from a similar ticket.

Competitor review: [sprint-25c](competitor-reviews/sprint-25c-help-articles.md). Previews: [previews/sprint-25c](previews/sprint-25c/). Decision: [ADR-0060](../adr/0060-help-articles.md).

## Leader review (summary)

| Leaders do                                                                                                    | Their gap                                                                                             | We built                                                                                                                                                                                                                                                       |
| ------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Zendesk Knowledge Builder and Auto Knowledge Base, Freshdesk Freddy article generator, Zoho Desk suggestions. | Paid add-ons or apps; AI drafts can invent steps; drafts from raw tickets can carry personal details. | Drafts from a fixed ticket in one press, with personal details taken out first; only a supervisor or owner publishes; answers on the help page before the form and as the client types; suggestions on open tickets sent in one tap; "Did this fix it?" votes. |

## Delivered

- **API:** `desk_articles` (RLS, full-text index); draft from a fixed ticket with redaction (falls back without AI); list, search, edit, publish and take down (`desk.article.publish`, audited); published articles, search, article and vote on the public help page; suggestions and state for a ticket; module actions `desk.draft-article`, `desk.find-article`, `desk.publish-article`.
- **Web:** Help articles list and editor with the client's view beside it; "Turn this fix into a help article" on fixed tickets; "Articles that may answer this" with "Send it to the client" on open tickets; popular answers, search and as-you-type suggestions on the help page; the article page with "Did this fix it?".

## Verified

- **API:** 3 feature tests: redaction of emails, phone numbers, ID-like numbers and names; draft → publish → help page → search ("wifi driver") → vote → suggestion on a new ticket → take down; isolation (another workspace can't see or draft). Full suite 571 passed; PHPStan level 8 clean.
- **Web:** 7 tests: article text reading (never HTML); checking an AI draft and publishing; who publishes; suggestion sent to the client; drafting from a fixed ticket; help page answers as the client types; "No, I still need help".

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** the answer to yesterday's ticket becomes today's self-help in two presses, nothing personal goes to the AI or the public, and clients see answers before they have to ask.
- **Not 10:** drafting is per ticket rather than a list of questions that keep coming back; articles are text only (no pictures); later client messages still show in the Inbox rather than the ticket thread.
